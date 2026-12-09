<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Models\EntitlementOverride;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use Carbon\CarbonImmutable;

/**
 * What Bedaya staff can do to one academy's subscription, from the admin
 * console, inside that academy's scope: manual and enterprise terms,
 * invoices for anything Bedaya sells, bank-transfer payments, refunds,
 * negotiated limits, trial extensions and locking. Every action is in the
 * subscription's history and the audit log with the staff member's id.
 */
class BillingAdmin
{
    public function __construct(
        private readonly Invoicer $invoicer,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly Entitlements $entitlements,
        private readonly BillingSettings $settings,
    ) {}

    /**
     * Plan, kind (self_serve, manual, enterprise), interval, negotiated
     * price, contract details and auto-renewal. Changes no period and
     * issues no invoice by itself.
     *
     * @param  array{plan_id: string, kind: string, interval: string|null, price_override_minor: int|null, contract_reference: string|null, contract_notes: string|null, auto_renew: bool}  $terms
     */
    public function setTerms(Subscription $subscription, array $terms, string $staffUserId): void
    {
        $before = $subscription->only(array_keys($terms));
        $subscription->update($terms);
        $this->entitlements->forget();
        $this->lifecycle->event($subscription, 'terms_changed', null, null, ['before' => $before, 'after' => $terms], $staffUserId);
    }

    /**
     * Starts a paid period without a gateway payment (paid by contract or
     * transfer before the invoice, or a goodwill period).
     *
     * @throws BillingError
     */
    public function startPeriod(Subscription $subscription, CarbonImmutable $start, CarbonImmutable $end, string $reason, string $staffUserId): void
    {
        if ($end <= $start || $end->isPast()) {
            throw new BillingError(__('billing.period_invalid'));
        }

        $subscription->fill([
            'current_period_start' => $start,
            'current_period_end' => $end,
            'grace_ends_at' => null,
            'read_only_ends_at' => null,
            'cancelled_at' => null,
            'suspended_at' => null,
            'cancel_at_period_end' => false,
            'interval' => $subscription->interval ?? 'month',
        ]);
        $subscription->activated_at ??= now();
        $this->lifecycle->transition($subscription, Subscription::ACTIVE, 'period_set_by_staff', [
            'start' => $start->toIso8601String(), 'end' => $end->toIso8601String(), 'reason' => $reason,
        ], $staffUserId);
    }

    /** @throws BillingError */
    public function extendTrial(Subscription $subscription, CarbonImmutable $until, string $staffUserId): void
    {
        if ($until->isPast() || ! in_array($subscription->status, [Subscription::TRIALING, Subscription::READ_ONLY, Subscription::SUSPENDED], true) || $subscription->activated_at !== null) {
            throw new BillingError(__('billing.trial_not_extendable'));
        }

        $subscription->fill(['trial_ends_at' => $until, 'read_only_ends_at' => null, 'suspended_at' => null]);
        $this->lifecycle->transition($subscription, Subscription::TRIALING, 'trial_extended', ['until' => $until->toIso8601String()], $staffUserId);
    }

    /**
     * An invoice written by staff: a plan period (with the catalogue or
     * negotiated price) or free lines for services Bedaya sells.
     *
     * @param  array{purpose: string, plan_id?: string|null, interval?: string|null, period_start?: string|null, lines?: list<array{description: string, amount_minor: int, quantity?: int}>, due_at: string, notes?: string|null}  $data
     *
     * @throws BillingError
     */
    public function issueInvoice(Subscription $subscription, array $data, string $staffUserId): SaasInvoice
    {
        $attributes = ['due_at' => CarbonImmutable::parse($data['due_at'])->endOfDay(), 'notes' => $data['notes'] ?? null, 'issued_by' => $staffUserId];

        if (in_array($data['purpose'], [SaasInvoice::NEW_PERIOD, SaasInvoice::RENEWAL], true)) {
            $plan = Plan::query()->whereKey($data['plan_id'] ?? null)->firstOrFail();
            $interval = (string) ($data['interval'] ?? 'month');
            $start = isset($data['period_start']) ? CarbonImmutable::parse($data['period_start']) : now();
            $lines = $this->invoicer->periodLines($subscription, $plan, $interval);
            $invoice = $this->invoicer->create($subscription, $data['purpose'], $lines, [
                ...$attributes,
                'plan_id' => $plan->id,
                'interval' => $interval,
                'period_start' => $start,
                'period_end' => Invoicer::addInterval($start, $interval),
            ]);
        } else {
            $lines = array_map(fn (array $l) => [
                'kind' => 'service',
                'description' => ['ar' => $l['description'], 'en' => $l['description']],
                'quantity' => (int) ($l['quantity'] ?? 1),
                'unit_minor' => (int) $l['amount_minor'],
            ], $data['lines'] ?? []);

            if ($lines === []) {
                throw new BillingError(__('billing.lines_required'));
            }

            $invoice = $this->invoicer->create($subscription, SaasInvoice::SERVICE, $lines, $attributes);
        }

        $this->lifecycle->event($subscription, 'invoice_issued', null, null, ['invoice' => $invoice->number, 'total_minor' => $invoice->total_minor, 'by_staff' => true], $staffUserId);
        $this->lifecycle->notifyOwners('billing_invoice', [
            'number' => $invoice->number,
            'amount' => SubscriptionLifecycle::money($invoice->total_minor, $invoice->currency),
            'date' => $invoice->due_at->toDateString(),
        ], $invoice);

        return $invoice;
    }

    /** @throws BillingError */
    public function voidInvoice(SaasInvoice $invoice, string $reason, string $staffUserId): void
    {
        if (! $invoice->isOpen()) {
            throw new BillingError(__('billing.invoice_not_open'));
        }

        $invoice->update(['status' => 'void', 'voided_at' => now(), 'notes' => trim(($invoice->notes ?? '')."\n".$reason)]);
        $this->lifecycle->event($invoice->subscription, 'invoice_voided', null, null, ['invoice' => $invoice->number, 'reason' => $reason], $staffUserId);
    }

    public function clearReview(SaasInvoice $invoice, string $note, string $staffUserId): void
    {
        $invoice->update(['review_reason' => null, 'notes' => trim(($invoice->notes ?? '')."\n".$note)]);
        $this->lifecycle->event($invoice->subscription, 'invoice_reviewed', null, null, ['invoice' => $invoice->number, 'note' => $note], $staffUserId);
    }

    /**
     * @param  int|null  $value  null: unlimited
     *
     * @throws BillingError
     */
    public function setOverride(string $key, ?int $value, string $reason, ?CarbonImmutable $expiresAt, string $staffUserId): EntitlementOverride
    {
        $definition = config("m3een.entitlements.{$key}") ?? throw new BillingError(__('billing.unknown_entitlement'));
        if ($definition['type'] === 'feature') {
            $value = $value === null ? 1 : min(1, max(0, $value));
        }

        $override = EntitlementOverride::query()->updateOrCreate(['key' => $key], [
            'value' => $value,
            'reason' => $reason,
            'approved_by' => $staffUserId,
            'expires_at' => $expiresAt,
        ]);
        $this->entitlements->forget();

        return $override;
    }

    public function removeOverride(EntitlementOverride $override): void
    {
        $override->delete();
        $this->entitlements->forget();
    }

    /** Suspends the academy whatever it pays, until staff unlock it. */
    public function lock(Subscription $subscription, string $reason, string $staffUserId): void
    {
        $subscription->fill(['locked_at' => now(), 'lock_reason' => $reason, 'suspended_at' => now()]);
        $this->lifecycle->transition($subscription, Subscription::SUSPENDED, 'locked', ['reason' => $reason], $staffUserId);
    }

    /** Back to the state its dates call for. */
    public function unlock(Subscription $subscription, string $staffUserId): void
    {
        $now = CarbonImmutable::now();
        $subscription->fill(['locked_at' => null, 'lock_reason' => null, 'suspended_at' => null]);

        [$status, $extra] = match (true) {
            $subscription->current_period_end !== null && $subscription->current_period_end > $now => [Subscription::ACTIVE, []],
            $subscription->activated_at === null && $subscription->trial_ends_at !== null && $subscription->trial_ends_at > $now => [Subscription::TRIALING, []],
            default => [Subscription::READ_ONLY, ['read_only_ends_at' => $now->addDays($this->settings->int('read_only_days'))]],
        };

        $subscription->fill($extra);
        $this->lifecycle->transition($subscription, $status, 'unlocked', [], $staffUserId);
    }
}
