<?php

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Billing\Services\BillingSettings;
use App\Modules\Billing\Services\SubscriptionLifecycle;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Moves every subscription that has something due along its lifecycle,
 * one academy at a time inside that academy's own scope, and asks Bedaya's
 * gateway about invoices still waiting for payment. The list of academies
 * comes from a SECURITY DEFINER function that returns ids only.
 */
class RunBilling extends Command
{
    protected $signature = 'm3een:billing-run';

    protected $description = 'Advance M3een subscriptions (trial end, renewals, grace, read-only, suspension)';

    public function handle(DatabaseScope $scope, SubscriptionLifecycle $lifecycle, BillingPayments $payments, BillingSettings $settings): int
    {
        $now = CarbonImmutable::now();
        $rows = DB::select('SELECT DISTINCT tenant_id FROM m3een_billing_tenants_due(?, ?)', [
            $now->toIso8601String(),
            $now->addDays($settings->int('renewal_notice_days'))->toIso8601String(),
        ]);
        $counts = [];

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            try {
                $done = $scope->run($tenant, function () use ($tenant, $lifecycle, $payments, $now) {
                    $tenant->refresh();
                    $done = [];
                    $recheckBefore = $now->subMinutes((int) config('m3een.billing.recheck_after_minutes', 10));

                    $open = SaasInvoice::query()->where('status', 'open')->whereNotNull('gateway_ref')
                        ->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<', $recheckBefore))
                        ->where('updated_at', '<', $recheckBefore)
                        ->get();
                    foreach ($open as $invoice) {
                        if ($payments->refresh($invoice)) {
                            $done[] = 'paid';
                        }
                    }

                    $subscription = Subscription::query()->with(['plan', 'scheduledPlan'])->lockForUpdate()->first();

                    return [...$done, ...($subscription ? $lifecycle->advance($subscription, $now) : [])];
                });
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            foreach ($done as $what) {
                $counts[$what] = ($counts[$what] ?? 0) + 1;
            }
        }

        $this->info(sprintf('%d academies checked. %s', count($rows), collect($counts)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', ') ?: 'Nothing changed.'));

        return self::SUCCESS;
    }
}
