<?php

namespace App\Modules\Billing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Models\Addon;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Billing\Services\BillingGateway;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Billing\Services\PlanChanges;
use App\Modules\Billing\Services\SubscriptionLifecycle;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The academy's own M3een plan page: plan, status, what it uses against
 * its limits, plans to choose from, add-ons, invoices and history.
 *
 * subscription.view (owner, academy admin, accountant) sees it;
 * subscription.manage (owner) changes and pays. It stays reachable when
 * the academy is read-only, suspended or cancelled.
 */
class BillingController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Entitlements $entitlements,
    ) {}

    public function show(Request $request, BillingGateway $gateway): Response
    {
        $this->authorizeView();
        $subscription = $this->subscription();
        $tenant = $this->context->require();
        $locale = app()->getLocale();

        $plans = Plan::query()->with(['prices', 'entitlements'])->where('status', 'active')->where('is_public', true)->orderBy('sort_order')->get()
            ->filter(fn (Plan $p) => ! $p->is_trial && ($p->tenant_type === null || $p->tenant_type === $tenant->type));

        $held = SubscriptionAddon::query()->where('subscription_id', $subscription->id)->get()->keyBy('addon_id');
        $addons = Addon::query()->with('prices')->where('status', 'active')->orderBy('sort_order')->get()
            ->filter(fn (Addon $a) => $a->availableOn($subscription->plan) || $held->has($a->id));

        return Inertia::render('manage/billing/index', [
            'subscription' => [
                'status' => $subscription->status,
                'kind' => $subscription->kind,
                'plan' => ['id' => $subscription->plan->id, 'code' => $subscription->plan->code, 'name' => $subscription->plan->label($locale), 'isTrial' => $subscription->plan->is_trial],
                'interval' => $subscription->interval,
                'currency' => $subscription->currency,
                'trialEndsAt' => $subscription->trial_ends_at?->toIso8601String(),
                'periodStart' => $subscription->current_period_start?->toIso8601String(),
                'periodEnd' => $subscription->current_period_end?->toIso8601String(),
                'graceEndsAt' => $subscription->grace_ends_at?->toIso8601String(),
                'readOnlyEndsAt' => $subscription->read_only_ends_at?->toIso8601String(),
                'cancelAtPeriodEnd' => $subscription->cancel_at_period_end,
                'cancelledAt' => $subscription->cancelled_at?->toIso8601String(),
                'scheduled' => $subscription->scheduledPlan === null && $subscription->scheduled_interval === null ? null : [
                    'plan' => ($subscription->scheduledPlan ?? $subscription->plan)->label($locale),
                    'interval' => $subscription->scheduled_interval ?? $subscription->interval,
                ],
                'locked' => $subscription->isLocked(),
                'contractReference' => $subscription->contract_reference,
            ],
            'usage' => $this->entitlements->summary(),
            'plans' => $plans->values()->map(fn (Plan $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->label($locale),
                'custom' => $p->is_custom,
                'prices' => [
                    'month' => $p->priceFor('month', $subscription->currency),
                    'year' => $p->priceFor('year', $subscription->currency),
                ],
                'entitlements' => $p->entitlementValues(),
            ]),
            'addons' => $addons->values()->map(fn (Addon $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->label($locale),
                'key' => $a->entitlement_key,
                'increment' => $a->increment,
                'max' => $a->max_quantity,
                'available' => $a->availableOn($subscription->plan),
                'price' => $subscription->interval ? $a->priceFor($subscription->interval, $subscription->currency) : $a->priceFor('month', $subscription->currency),
                'quantity' => (int) ($held[$a->id]->quantity ?? 0),
                'scheduledQuantity' => $held[$a->id]->scheduled_quantity ?? null,
            ]),
            'invoices' => SaasInvoice::query()->orderByDesc('created_at')->limit(50)->get()->map(fn (SaasInvoice $i) => self::invoiceRow($i)),
            'history' => SubscriptionEvent::query()->orderByDesc('occurred_at')->limit(20)->get(['type', 'from_status', 'to_status', 'occurred_at'])
                ->map(fn (SubscriptionEvent $e) => ['type' => $e->type, 'from' => $e->from_status, 'to' => $e->to_status, 'at' => $e->occurred_at->toIso8601String()]),
            'canManage' => Gate::allows('subscription.manage'),
            'canPayOnline' => $gateway->isConfigured(),
        ]);
    }

    public function choosePlan(Request $request, PlanChanges $changes): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate([
            'plan_id' => ['required', 'uuid'],
            'interval' => ['required', Rule::in(['month', 'year'])],
        ]);
        $plan = Plan::query()->findOrFail($data['plan_id']);

        $invoice = $changes->choosePlan($this->subscription(), $plan, $data['interval']);

        if ($invoice !== null && $invoice->isOpen()) {
            return redirect()->route('manage.billing.invoices.show', ['invoice' => $invoice->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $invoice === null ? __('billing.change_scheduled') : __('billing.plan_changed')]);

        return back();
    }

    public function addon(Request $request, string $addon, PlanChanges $changes): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:0', 'max:1000']]);
        $model = Addon::query()->findOrFail($addon);

        $invoice = $changes->setAddon($this->subscription(), $model, (int) $data['quantity']);

        if ($invoice !== null && $invoice->isOpen()) {
            return redirect()->route('manage.billing.invoices.show', ['invoice' => $invoice->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('billing.addons_updated')]);

        return back();
    }

    public function cancel(Request $request, PlanChanges $changes): RedirectResponse
    {
        $this->authorizeManage();
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $changes->cancel($this->subscription(), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('billing.cancelled')]);

        return back();
    }

    public function resume(PlanChanges $changes): RedirectResponse
    {
        $this->authorizeManage();
        $changes->resume($this->subscription());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('billing.resumed')]);

        return back();
    }

    public function invoice(string $invoice, BillingGateway $gateway): Response
    {
        $this->authorizeView();
        $model = SaasInvoice::query()->with(['lines', 'payments'])->findOrFail($invoice);
        $tenant = $this->context->require();
        $locale = app()->getLocale();

        return Inertia::render('manage/billing/invoice', [
            'invoice' => [
                ...self::invoiceRow($model),
                'subtotal' => $model->subtotal_minor,
                'credit' => $model->credit_minor,
                'periodStart' => $model->period_start?->toIso8601String(),
                'periodEnd' => $model->period_end?->toIso8601String(),
                'notes' => $model->notes,
                'lines' => $model->lines->map(fn ($l) => ['description' => $l->label($locale), 'quantity' => $l->quantity, 'unit' => $l->unit_minor, 'amount' => $l->amount_minor]),
                'payments' => $model->payments->map(fn ($p) => ['method' => $p->method, 'reference' => $p->reference, 'amount' => $p->amount_minor, 'currency' => $p->currency, 'at' => $p->occurred_at->toIso8601String()]),
            ],
            'billTo' => ['name' => $tenant->name, 'address' => $tenant->slug.'.'.config('m3een.root_domain')],
            'canPay' => Gate::allows('subscription.manage') && $model->isOpen() && ! $this->subscription()->isLocked(),
            'canPayOnline' => $gateway->isConfigured(),
            'bankInstructions' => config('m3een.billing.bank_transfer_instructions'),
        ]);
    }

    public function pay(Request $request, string $invoice, BillingPayments $payments): HttpResponse
    {
        $this->authorizeManage();
        $model = SaasInvoice::query()->findOrFail($invoice);
        if ($this->subscription()->isLocked()) {
            throw new BillingError(__('billing.locked'));
        }

        $url = $payments->checkout($model, $request->user(), app()->getLocale());

        return $url === null
            ? redirect()->route('manage.billing.invoices.show', ['invoice' => $model->id])
            : Inertia::location($url);
    }

    /**
     * The gateway sends the owner back here. Whatever the address says, the
     * server asks the gateway itself before anything changes.
     */
    public function returned(string $invoice, BillingPayments $payments): RedirectResponse
    {
        $this->authorizeView();
        $model = SaasInvoice::query()->findOrFail($invoice);
        $paid = $payments->refresh($model);

        Inertia::flash('toast', $paid || $model->refresh()->status === 'paid'
            ? ['type' => 'success', 'message' => __('billing.payment_confirmed')]
            : ['type' => 'info', 'message' => __('billing.payment_pending')]);

        return redirect()->route('manage.billing.invoices.show', ['invoice' => $model->id]);
    }

    /** @return array<string, mixed> */
    public static function invoiceRow(SaasInvoice $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->number,
            'purpose' => $i->purpose,
            'status' => $i->status,
            'total' => $i->total_minor,
            'currency' => $i->currency,
            'dueAt' => $i->due_at->toIso8601String(),
            'paidAt' => $i->paid_at?->toIso8601String(),
            'issuedAt' => $i->created_at->toIso8601String(),
            'review' => $i->review_reason,
        ];
    }

    private function subscription(): Subscription
    {
        return Subscription::query()->with(['plan', 'scheduledPlan'])->firstOrFail();
    }

    private function authorizeView(): void
    {
        abort_unless(Gate::allows('subscription.view') || Gate::allows('subscription.manage'), 403);
    }

    private function authorizeManage(): void
    {
        abort_unless(Gate::allows('subscription.manage'), 403);
    }
}
