<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\SaasInvoiceLine;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Notifications\Services\Audience;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;

/**
 * The subscription's states and the only place they change:
 *
 *   trialing ─(trial ends unpaid)──────────────▶ read_only
 *   trialing / any ─(new plan paid)────────────▶ active
 *   active ─(period ends, renewal unpaid)──────▶ past_due (grace period)
 *   past_due ─(grace ends)─────────────────────▶ read_only
 *   read_only ─(read_only_days pass)───────────▶ suspended
 *   active ─(cancelled, period ends)───────────▶ cancelled
 *   past_due / read_only / suspended / cancelled ─(paid)─▶ active
 *
 * tenants.status follows every change. No state deletes or hides any of
 * the academy's data: read-only refuses changes, suspended and cancelled
 * show a notice (the owner can still reach the billing page and pay).
 */
class SubscriptionLifecycle
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly BillingSettings $settings,
        private readonly Invoicer $invoicer,
        private readonly Entitlements $entitlements,
        private readonly Notifier $notifier,
        private readonly Audience $audience,
    ) {}

    /** Called once when the academy is created, inside its scope. */
    public function startTrial(Tenant $tenant): Subscription
    {
        $endsAt = now()->addDays($this->settings->int('trial_days'));

        $subscription = Subscription::query()->create([
            'plan_id' => Plan::trial()->id,
            'status' => Subscription::TRIALING,
            'currency' => $this->settings->currency(),
            'trial_ends_at' => $endsAt,
        ]);

        $this->event($subscription, 'trial_started', null, Subscription::TRIALING, ['trial_ends_at' => $endsAt->toIso8601String()]);

        return $subscription;
    }

    /**
     * Moves the subscription on according to the clock: trial end, renewal
     * invoice, period end, grace end, read-only end. Safe to run any number
     * of times.
     *
     * @return list<string> what happened
     */
    public function advance(Subscription $subscription, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $done = [];

        if ($subscription->isLocked()) {
            return $done;
        }

        if ($subscription->status === Subscription::TRIALING && $subscription->trial_ends_at !== null && $subscription->trial_ends_at <= $now) {
            $this->toReadOnly($subscription, 'trial_ended', $now);
            $done[] = 'trial_ended';
        }

        if ($subscription->status === Subscription::ACTIVE && $subscription->current_period_end !== null) {
            $noticeFrom = $subscription->current_period_end->subDays($this->settings->int('renewal_notice_days'));

            if ($now >= $noticeFrom && $subscription->auto_renew && ! $subscription->cancel_at_period_end && $this->issueRenewal($subscription)) {
                $done[] = 'renewal_invoiced';
            }

            if ($subscription->current_period_end <= $now) {
                if ($subscription->cancel_at_period_end) {
                    $this->invoicer->voidOpen($subscription, [SaasInvoice::RENEWAL]);
                    $subscription->cancelled_at = $now;
                    $this->transition($subscription, Subscription::CANCELLED, 'cancelled');
                    $done[] = 'cancelled';
                } else {
                    $subscription->grace_ends_at = $subscription->current_period_end->addDays($this->settings->int('grace_days'));
                    $this->transition($subscription, Subscription::PAST_DUE, 'past_due', ['grace_ends_at' => $subscription->grace_ends_at->toIso8601String()]);
                    $this->notifyOwners('billing_past_due', ['date' => $subscription->grace_ends_at->toDateString()]);
                    $done[] = 'past_due';
                }
            }
        }

        if ($subscription->status === Subscription::PAST_DUE && $subscription->grace_ends_at !== null && $subscription->grace_ends_at <= $now) {
            $this->toReadOnly($subscription, 'grace_ended', $now);
            $done[] = 'read_only';
        }

        if ($subscription->status === Subscription::READ_ONLY && $subscription->read_only_ends_at !== null && $subscription->read_only_ends_at <= $now) {
            $subscription->suspended_at = $now;
            $this->transition($subscription, Subscription::SUSPENDED, 'suspended');
            $this->notifyOwners('billing_suspended', []);
            $done[] = 'suspended';
        }

        return $done;
    }

    /**
     * Issues the invoice for the next period (scheduled plan and add-on
     * quantities included) unless one is already open.
     */
    public function issueRenewal(Subscription $subscription): ?SaasInvoice
    {
        $start = $subscription->current_period_end;
        $exists = SaasInvoice::query()
            ->where('subscription_id', $subscription->id)
            ->where('purpose', SaasInvoice::RENEWAL)
            ->whereIn('status', ['open', 'paid'])
            ->where('period_start', $start)
            ->exists();

        if ($exists) {
            return null;
        }

        $plan = $subscription->scheduledPlan ?? $subscription->plan;
        $interval = $subscription->scheduled_interval ?? $subscription->interval ?? 'month';

        $invoice = $this->invoicer->create($subscription, SaasInvoice::RENEWAL, $this->invoicer->periodLines($subscription, $plan, $interval), [
            'plan_id' => $plan->id,
            'interval' => $interval,
            'period_start' => $start,
            'period_end' => Invoicer::addInterval($start, $interval),
            'due_at' => $start,
        ]);

        $this->event($subscription, 'invoice_issued', null, null, ['invoice' => $invoice->number, 'total_minor' => $invoice->total_minor]);
        $this->notifyOwners('billing_invoice', ['number' => $invoice->number, 'amount' => self::money($invoice->total_minor, $invoice->currency), 'date' => $invoice->due_at->toDateString()], $invoice);

        return $invoice;
    }

    /**
     * Applies a paid invoice: a new or renewed period, a plan change,
     * add-on units. Called by BillingPayments inside its transaction.
     */
    public function invoicePaid(SaasInvoice $invoice): void
    {
        /** @var Subscription $subscription */
        $subscription = Subscription::query()->whereKey($invoice->subscription_id)->lockForUpdate()->firstOrFail();
        $from = $subscription->status;
        $now = CarbonImmutable::now();

        if (in_array($invoice->purpose, [SaasInvoice::NEW_PERIOD, SaasInvoice::RENEWAL], true)) {
            $continues = $invoice->purpose === SaasInvoice::RENEWAL
                && in_array($from, [Subscription::ACTIVE, Subscription::PAST_DUE], true)
                && $invoice->period_start !== null;
            $start = $continues ? $invoice->period_start : $now;

            $subscription->fill([
                'plan_id' => $invoice->plan_id,
                'interval' => $invoice->interval,
                'current_period_start' => $start,
                'current_period_end' => Invoicer::addInterval($start, (string) $invoice->interval),
                'period_amount_minor' => $invoice->subtotal_minor,
                'grace_ends_at' => null,
                'read_only_ends_at' => null,
                'cancel_at_period_end' => false,
                'cancel_reason' => null,
                'scheduled_plan_id' => null,
                'scheduled_interval' => null,
                'cancelled_at' => null,
                'suspended_at' => null,
            ]);
            $subscription->activated_at ??= $now;
            $this->syncAddons($subscription, $invoice);
            $this->invoicer->voidOpen($subscription, [SaasInvoice::NEW_PERIOD, SaasInvoice::RENEWAL], $invoice->id);

            $type = match (true) {
                $from === Subscription::TRIALING => 'activated',
                $from === Subscription::ACTIVE && $invoice->purpose === SaasInvoice::NEW_PERIOD => 'plan_changed',
                in_array($from, [Subscription::ACTIVE, Subscription::PAST_DUE], true) => 'renewed',
                default => 'reactivated',
            };
            $this->transition($subscription, Subscription::ACTIVE, $type, ['invoice' => $invoice->number, 'plan' => $subscription->plan()->value('code')]);
        } elseif ($invoice->purpose === SaasInvoice::ADDON) {
            foreach ($invoice->lines()->whereNotNull('addon_id')->get() as $line) {
                $row = SubscriptionAddon::query()->firstOrNew(['subscription_id' => $subscription->id, 'addon_id' => $line->addon_id]);
                $row->quantity = ($row->exists ? $row->quantity : 0) + $line->quantity;
                $row->scheduled_quantity = null;
                $row->save();
            }
            $subscription->period_amount_minor += $invoice->subtotal_minor;
            $subscription->save();
            $this->event($subscription, 'addons_added', null, null, ['invoice' => $invoice->number]);
        }

        $this->entitlements->forget();
    }

    /** Sets add-on quantities to those the period invoice paid for. */
    private function syncAddons(Subscription $subscription, SaasInvoice $invoice): void
    {
        $paid = $invoice->lines()->whereNotNull('addon_id')->get()->mapWithKeys(fn (SaasInvoiceLine $l) => [$l->addon_id => $l->quantity]);

        foreach (SubscriptionAddon::query()->where('subscription_id', $subscription->id)->get() as $row) {
            $row->update(['quantity' => (int) ($paid[$row->addon_id] ?? 0), 'scheduled_quantity' => null]);
        }

        foreach ($paid as $addonId => $quantity) {
            SubscriptionAddon::query()->firstOrCreate(['subscription_id' => $subscription->id, 'addon_id' => $addonId], ['quantity' => $quantity]);
        }
    }

    private function toReadOnly(Subscription $subscription, string $type, CarbonImmutable $now): void
    {
        $subscription->read_only_ends_at = $now->addDays($this->settings->int('read_only_days'));
        $this->transition($subscription, Subscription::READ_ONLY, $type, ['read_only_ends_at' => $subscription->read_only_ends_at->toIso8601String()]);
        $this->notifyOwners('billing_read_only', ['date' => $subscription->read_only_ends_at->toDateString()]);
    }

    /**
     * Saves the subscription in its new status, sets tenants.status to
     * match and records the event.
     *
     * @param  array<string, mixed>  $data
     */
    public function transition(Subscription $subscription, string $to, string $type, array $data = [], ?string $actorUserId = null): void
    {
        $from = $subscription->getOriginal('status');
        $subscription->status = $to;
        $subscription->save();

        $tenant = $this->context->require();
        $tenantStatus = Subscription::TENANT_STATUS[$to];
        if ($tenant->status !== $tenantStatus) {
            $tenant->status = $tenantStatus;
            $tenant->save();
        }

        $this->event($subscription, $type, $from, $to, $data, $actorUserId);
    }

    /** @param  array<string, mixed>  $data */
    public function event(Subscription $subscription, string $type, ?string $from, ?string $to, array $data = [], ?string $actorUserId = null): void
    {
        SubscriptionEvent::query()->create([
            'subscription_id' => $subscription->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'data' => $data,
            'actor_user_id' => $actorUserId ?? (Auth::hasUser() ? Auth::id() : null),
            'occurred_at' => now(),
        ]);
    }

    /**
     * Tells the academy's owners (in the app and by email).
     *
     * @param  array<string, string|int|null>  $data
     */
    public function notifyOwners(string $type, array $data, ?SaasInvoice $invoice = null): void
    {
        $owners = $this->audience->withRoles(['owner']);
        $url = $invoice ? route('manage.billing.invoices.show', ['invoice' => $invoice->id], false) : route('manage.billing.show', [], false);

        $this->notifier->send($owners, $type, $data, $url);
    }

    public static function money(int $minor, string $currency): string
    {
        return number_format($minor / 100, 2).' '.$currency;
    }
}
