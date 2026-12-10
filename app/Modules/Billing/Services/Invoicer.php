<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Models\Addon;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Builds Bedaya's invoices to the academy in scope. Amounts are always
 * read from the catalogue (or the academy's negotiated price), never from
 * the request.
 */
class Invoicer
{
    public function __construct(private readonly BillingSettings $settings) {}

    public static function addInterval(CarbonImmutable $start, string $interval): CarbonImmutable
    {
        return $interval === 'year' ? $start->addYearNoOverflow() : $start->addMonthNoOverflow();
    }

    public function nextNumber(): string
    {
        $n = (int) DB::selectOne("SELECT nextval('saas_invoice_number_seq') AS n")->n;

        return sprintf('M3-%s-%06d', now()->format('Y'), $n);
    }

    /** The price of one period of the plan for this academy. */
    public function planPrice(Subscription $subscription, Plan $plan, string $interval): int
    {
        if ($subscription->price_override_minor !== null && $plan->id === $subscription->plan_id && $interval === $subscription->interval) {
            return $subscription->price_override_minor;
        }

        $price = $plan->priceFor($interval, $subscription->currency);
        if ($price === null) {
            throw new BillingError(__('billing.no_price'));
        }

        return $price;
    }

    /**
     * Plan and add-on lines for one full period. Add-ons that the plan does
     * not offer are left out (and end with the period).
     *
     * @param  array<string, int>|null  $quantities  addon_id => quantity; null: the academy's (next-period) quantities
     * @return list<array<string, mixed>>
     */
    public function periodLines(Subscription $subscription, Plan $plan, string $interval, ?array $quantities = null): array
    {
        $lines = [[
            'kind' => 'plan',
            'plan_id' => $plan->id,
            'description' => self::planDescription($plan, $interval),
            'quantity' => 1,
            'unit_minor' => $this->planPrice($subscription, $plan, $interval),
        ]];

        $quantities ??= SubscriptionAddon::query()
            ->where('subscription_id', $subscription->id)
            ->get()
            ->mapWithKeys(fn (SubscriptionAddon $a) => [$a->addon_id => $a->scheduled_quantity ?? $a->quantity])
            ->all();

        $addons = Addon::query()->with('prices')->whereIn('id', array_keys(array_filter($quantities)))->orderBy('sort_order')->get();
        foreach ($addons as $addon) {
            $price = $addon->priceFor($interval, $subscription->currency);
            if (! $addon->availableOn($plan) || $price === null) {
                continue;
            }

            $lines[] = [
                'kind' => 'addon',
                'addon_id' => $addon->id,
                'description' => $addon->name,
                'quantity' => $quantities[$addon->id],
                'unit_minor' => $price,
            ];
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $attributes
     */
    public function create(Subscription $subscription, string $purpose, array $lines, array $attributes = [], int $credit = 0): SaasInvoice
    {
        $subtotal = 0;
        foreach ($lines as $i => $line) {
            $lines[$i]['amount_minor'] = (int) $line['unit_minor'] * (int) $line['quantity'];
            $subtotal += $lines[$i]['amount_minor'];
        }
        $credit = max(0, min($credit, $subtotal));

        $invoice = SaasInvoice::query()->create([
            'subscription_id' => $subscription->id,
            'number' => $this->nextNumber(),
            'purpose' => $purpose,
            'status' => 'open',
            'currency' => $subscription->currency,
            'subtotal_minor' => $subtotal,
            'credit_minor' => $credit,
            'total_minor' => $subtotal - $credit,
            'due_at' => now()->addDays($this->settings->int('invoice_due_days')),
            ...$attributes,
        ]);

        foreach ($lines as $line) {
            $invoice->lines()->create($line);
        }

        return $invoice;
    }

    /**
     * Voids open invoices of these purposes (they are replaced or no longer apply).
     *
     * @param  list<string>  $purposes
     */
    public function voidOpen(Subscription $subscription, array $purposes, ?string $except = null): int
    {
        return SaasInvoice::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', 'open')
            ->whereIn('purpose', $purposes)
            ->when($except, fn ($q) => $q->where('id', '<>', $except))
            ->get()
            ->each(fn (SaasInvoice $i) => $i->update(['status' => 'void', 'voided_at' => now()]))
            ->count();
    }

    /** @return array{ar: string, en: string} */
    public static function planDescription(Plan $plan, string $interval): array
    {
        return [
            'ar' => 'اشتراك مَعين، باقة '.($plan->name['ar'] ?? $plan->code).($interval === 'year' ? ' (سنوي)' : ' (شهري)'),
            'en' => 'M3een '.($plan->name['en'] ?? $plan->code).' plan'.($interval === 'year' ? ' (yearly)' : ' (monthly)'),
        ];
    }
}
