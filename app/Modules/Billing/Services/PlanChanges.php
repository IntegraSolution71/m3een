<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Models\Addon;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * What an academy owner can do with the subscription by themselves:
 * choose or change a plan, add or remove add-on units, cancel and resume.
 *
 * A change that costs more (upgrade, monthly to yearly, more add-ons)
 * starts when it is paid, with a credit for the unused part of the
 * current period. A change that costs less (downgrade, fewer add-ons)
 * waits for the end of the paid period, so nobody pays twice and nothing
 * already paid for is taken away early.
 */
class PlanChanges
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Invoicer $invoicer,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly BillingPayments $payments,
    ) {}

    /**
     * @return SaasInvoice|null the invoice to pay, or null when the change was scheduled
     *
     * @throws BillingError
     */
    public function choosePlan(Subscription $subscription, Plan $plan, string $interval): ?SaasInvoice
    {
        $this->ensureSelfServe($subscription);

        if (! $plan->isSelectableBy($this->context->require()->type)) {
            throw new BillingError(__('billing.plan_unavailable'));
        }

        $newPrice = $this->periodTotal($subscription, $plan, $interval);

        if ($subscription->status === Subscription::ACTIVE && $subscription->current_period_end !== null) {
            if ($plan->id === $subscription->plan_id && $interval === $subscription->interval) {
                // Staying: drop any change that was waiting for the period end.
                if ($subscription->scheduled_plan_id !== null || $subscription->scheduled_interval !== null) {
                    $subscription->update(['scheduled_plan_id' => null, 'scheduled_interval' => null]);
                    $this->invoicer->voidOpen($subscription, [SaasInvoice::RENEWAL]);
                    $this->lifecycle->event($subscription, 'change_withdrawn', null, null);
                }

                return null;
            }

            if (! $this->costsMore($subscription, $plan, $interval, $newPrice)) {
                $subscription->update(['scheduled_plan_id' => $plan->id, 'scheduled_interval' => $interval]);
                $this->invoicer->voidOpen($subscription, [SaasInvoice::RENEWAL]);
                $this->lifecycle->event($subscription, 'downgrade_scheduled', null, null, ['plan' => $plan->code, 'interval' => $interval]);

                return null;
            }

            [$remaining, $total] = $this->periodFraction($subscription);
            $credit = (int) floor($subscription->period_amount_minor * $remaining / max(1, $total));

            return $this->newPeriodInvoice($subscription, $plan, $interval, $credit);
        }

        // Trial, past due, read-only, suspended or cancelled: a fresh period
        // from the day of payment, full price.
        return $this->newPeriodInvoice($subscription, $plan, $interval, 0);
    }

    /**
     * @return SaasInvoice|null the invoice for the extra units, or null when nothing is to pay now
     *
     * @throws BillingError
     */
    public function setAddon(Subscription $subscription, Addon $addon, int $quantity): ?SaasInvoice
    {
        $this->ensureSelfServe($subscription);

        if ($subscription->status !== Subscription::ACTIVE || $subscription->current_period_end === null) {
            throw new BillingError(__('billing.addons_need_plan'));
        }

        if (! $addon->availableOn($subscription->plan) || $quantity < 0 || $quantity > $addon->max_quantity) {
            throw new BillingError(__('billing.addon_unavailable'));
        }

        $row = SubscriptionAddon::query()->firstOrNew(['subscription_id' => $subscription->id, 'addon_id' => $addon->id]);
        $current = $row->exists ? $row->quantity : 0;

        if ($quantity <= $current) {
            $row->quantity = $current;
            $row->scheduled_quantity = $quantity === $current ? null : $quantity;
            $row->save();
            $this->invoicer->voidOpen($subscription, [SaasInvoice::RENEWAL]);
            $this->lifecycle->event($subscription, 'addon_scheduled', null, null, ['addon' => $addon->code, 'quantity' => $quantity]);

            return null;
        }

        $unit = $addon->priceFor((string) $subscription->interval, $subscription->currency)
            ?? throw new BillingError(__('billing.no_price'));
        [$remaining, $total] = $this->periodFraction($subscription);
        $prorated = (int) ceil($unit * $remaining / max(1, $total));

        $this->invoicer->voidOpen($subscription, [SaasInvoice::ADDON]);
        $invoice = $this->invoicer->create($subscription, SaasInvoice::ADDON, [[
            'kind' => 'addon',
            'addon_id' => $addon->id,
            'description' => $addon->name,
            'quantity' => $quantity - $current,
            'unit_minor' => $prorated,
        ]], ['due_at' => now()->addDay()]);

        if ($row->exists && $row->scheduled_quantity !== null) {
            $row->update(['scheduled_quantity' => null]);
        }

        $this->settleIfFree($invoice);

        return $invoice;
    }

    /** @throws BillingError */
    public function cancel(Subscription $subscription, ?string $reason): void
    {
        $this->ensureNotLocked($subscription);

        if ($subscription->status === Subscription::ACTIVE) {
            $subscription->update(['cancel_at_period_end' => true, 'cancel_reason' => $reason]);
            $this->invoicer->voidOpen($subscription, [SaasInvoice::RENEWAL, SaasInvoice::NEW_PERIOD, SaasInvoice::ADDON]);
            $this->lifecycle->event($subscription, 'cancel_scheduled', null, null, ['ends_at' => $subscription->current_period_end?->toIso8601String()]);

            return;
        }

        if ($subscription->status === Subscription::CANCELLED) {
            return;
        }

        // Nothing paid is running: the academy stops now (and keeps its data).
        $this->invoicer->voidOpen($subscription, [SaasInvoice::RENEWAL, SaasInvoice::NEW_PERIOD, SaasInvoice::ADDON]);
        $subscription->fill(['cancel_reason' => $reason, 'cancelled_at' => now()]);
        $this->lifecycle->transition($subscription, Subscription::CANCELLED, 'cancelled');
    }

    /** @throws BillingError */
    public function resume(Subscription $subscription): void
    {
        $this->ensureNotLocked($subscription);

        if ($subscription->status !== Subscription::ACTIVE || ! $subscription->cancel_at_period_end) {
            throw new BillingError(__('billing.nothing_to_resume'));
        }

        $subscription->update(['cancel_at_period_end' => false, 'cancel_reason' => null]);
        $this->lifecycle->event($subscription, 'cancel_withdrawn', null, null);
    }

    private function newPeriodInvoice(Subscription $subscription, Plan $plan, string $interval, int $credit): SaasInvoice
    {
        $this->invoicer->voidOpen($subscription, [SaasInvoice::NEW_PERIOD]);
        $now = CarbonImmutable::now();

        $invoice = $this->invoicer->create($subscription, SaasInvoice::NEW_PERIOD, $this->invoicer->periodLines($subscription, $plan, $interval, $this->currentQuantities($subscription)), [
            'plan_id' => $plan->id,
            'interval' => $interval,
            'period_start' => $now,
            'period_end' => Invoicer::addInterval($now, $interval),
            'due_at' => $now->addDays(3),
        ], $credit);

        $this->lifecycle->event($subscription, 'plan_chosen', null, null, ['plan' => $plan->code, 'interval' => $interval, 'invoice' => $invoice->number]);
        $this->settleIfFree($invoice);

        return $invoice->refresh();
    }

    private function settleIfFree(SaasInvoice $invoice): void
    {
        if ($invoice->total_minor === 0) {
            $this->payments->settleWithoutPayment($invoice);
        }
    }

    /** @return array<string, int> add-ons currently held (a new period keeps them) */
    private function currentQuantities(Subscription $subscription): array
    {
        if (! $subscription->hasPaidPeriod()) {
            return [];
        }

        return SubscriptionAddon::query()
            ->where('subscription_id', $subscription->id)
            ->get()
            ->mapWithKeys(fn (SubscriptionAddon $a) => [$a->addon_id => $a->quantity])
            ->all();
    }

    private function periodTotal(Subscription $subscription, Plan $plan, string $interval): int
    {
        return array_sum(array_map(
            fn (array $l) => $l['unit_minor'] * $l['quantity'],
            $this->invoicer->periodLines($subscription, $plan, $interval, $this->currentQuantities($subscription)),
        ));
    }

    /**
     * Whether the change starts now (paid, with a credit) rather than at
     * the end of the period. Moving to a shorter billing period always
     * waits (a paid year is never cut short). Moving to a longer one on the
     * same plan starts now. Otherwise the monthly cost decides, so a yearly
     * discount never turns an upgrade into a "downgrade".
     */
    private function costsMore(Subscription $subscription, Plan $plan, string $interval, int $newPrice): bool
    {
        $months = fn (?string $i) => $i === 'year' ? 12 : 1;
        $current = (string) ($subscription->interval ?? 'month');

        if ($months($interval) < $months($current)) {
            return false;
        }

        if ($plan->id === $subscription->plan_id) {
            return $months($interval) > $months($current);
        }

        return $newPrice / $months($interval) > ($subscription->period_amount_minor ?? 0) / $months($current);
    }

    /** @return array{int, int} seconds left in the paid period, and its length */
    private function periodFraction(Subscription $subscription): array
    {
        $start = $subscription->current_period_start ?? now();
        $end = $subscription->current_period_end ?? now();
        $total = max(1, $end->getTimestamp() - $start->getTimestamp());
        $remaining = max(0, min($total, $end->getTimestamp() - now()->getTimestamp()));

        return [$remaining, $total];
    }

    /** @throws BillingError */
    private function ensureSelfServe(Subscription $subscription): void
    {
        $this->ensureNotLocked($subscription);

        if ($subscription->kind === 'enterprise') {
            throw new BillingError(__('billing.enterprise_contact'));
        }
    }

    /** @throws BillingError */
    private function ensureNotLocked(Subscription $subscription): void
    {
        if ($subscription->isLocked()) {
            throw new BillingError(__('billing.locked'));
        }
    }
}
