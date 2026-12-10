<?php

namespace App\Modules\Payments\Console;

use App\Modules\Payments\Services\Reconciler;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Scheduled every ten minutes (and daily with --verify-paid): retries
 * failed payment webhooks, asks gateways about pending orders, expires
 * old ones, and flags paid orders the gateway disagrees about. The list
 * of academies comes from a SECURITY DEFINER function returning ids only;
 * each academy is then reconciled inside its own scope.
 */
class ReconcilePayments extends Command
{
    protected $signature = 'm3een:payments-reconcile {--verify-paid : Also re-check orders paid in the last two days}';

    protected $description = 'Reconcile academy payments with their gateways';

    public function handle(DatabaseScope $scope, Reconciler $reconciler): int
    {
        $verify = (bool) $this->option('verify-paid');
        $rows = DB::select('SELECT tenant_id FROM m3een_payment_tenants_to_reconcile(?, ?)', [
            now()->subMinutes((int) config('m3een.payments.recheck_after_minutes', 10))->toIso8601String(),
            $verify ? now()->subDays(2)->toIso8601String() : null,
        ]);
        $totals = ['events' => 0, 'checked' => 0, 'expired' => 0, 'flagged' => 0];

        foreach ($rows as $row) {
            $tenant = (new Tenant)->forceFill(['id' => $row->tenant_id]);
            $tenant->exists = true;

            try {
                $result = $scope->run($tenant, function () use ($tenant, $reconciler, $verify) {
                    $tenant->refresh();

                    return $reconciler->run($verify);
                });
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $result[$key];
            }
        }

        $this->info(sprintf('%d academies: %d events retried, %d orders checked, %d expired, %d flagged.', count($rows), ...array_values($totals)));

        return self::SUCCESS;
    }
}
