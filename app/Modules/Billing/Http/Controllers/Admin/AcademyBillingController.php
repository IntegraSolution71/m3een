<?php

namespace App\Modules\Billing\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Billing\Models\EntitlementOverride;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Models\SubscriptionAddon;
use App\Modules\Billing\Models\SubscriptionEvent;
use App\Modules\Billing\Services\BillingAdmin;
use App\Modules\Billing\Services\BillingPayments;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * admin.m3een.io/billing/academies: each academy's commercial state.
 *
 * The list comes from a SECURITY DEFINER function that returns
 * commercial metadata only. One academy's subscription is read and changed
 * inside that academy's own scope, and only its billing tables are
 * touched: no course, student or order of the academy is read here.
 *
 * platform.billing.view / manage: invoices, payments, refunds.
 * platform.overrides.manage: terms, negotiated limits, trial, locking.
 */
class AcademyBillingController extends Controller
{
    public function __construct(private readonly DatabaseScope $scope) {}

    public function index(): Response
    {
        $this->authorizeView();

        return Inertia::render('admin/billing/academies', [
            'academies' => array_map(fn ($r) => [
                'id' => $r->tenant_id,
                'slug' => $r->slug,
                'name' => $r->name,
                'type' => $r->type,
                'tenantStatus' => $r->tenant_status,
                'plan' => $r->plan_code,
                'status' => $r->status,
                'kind' => $r->kind,
                'interval' => $r->interval,
                'periodEnd' => $r->current_period_end,
                'trialEndsAt' => $r->trial_ends_at,
                'locked' => (bool) $r->locked,
                'openInvoices' => (int) $r->open_invoices,
                'openAmount' => (int) $r->open_minor,
            ], DB::select('SELECT * FROM m3een_platform_billing_directory()')),
        ]);
    }

    public function show(Request $request, string $tenantId): Response
    {
        $this->authorizeView();

        $props = $this->inAcademy($request, $tenantId, function (Tenant $tenant) {
            $subscription = Subscription::query()->with(['plan', 'scheduledPlan'])->firstOrFail();

            return [
                'academy' => ['id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug, 'type' => $tenant->type, 'status' => $tenant->status],
                'subscription' => [
                    ...$subscription->only(['status', 'kind', 'interval', 'currency', 'price_override_minor', 'period_amount_minor', 'auto_renew', 'cancel_at_period_end', 'contract_reference', 'contract_notes', 'lock_reason']),
                    'plan_id' => $subscription->plan_id,
                    'plan' => $subscription->plan->code,
                    'scheduled_plan' => $subscription->scheduledPlan?->code,
                    'current_period_start' => $subscription->current_period_start?->toIso8601String(),
                    'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                    'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                    'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                    'read_only_ends_at' => $subscription->read_only_ends_at?->toIso8601String(),
                    'locked' => $subscription->isLocked(),
                ],
                'addons' => SubscriptionAddon::query()->with('addon')->where('subscription_id', $subscription->id)->get()
                    ->map(fn ($a) => ['code' => $a->addon->code, 'quantity' => $a->quantity, 'scheduled' => $a->scheduled_quantity]),
                'overrides' => EntitlementOverride::query()->orderBy('key')->get()
                    ->map(fn (EntitlementOverride $o) => ['id' => $o->id, 'key' => $o->key, 'value' => $o->value, 'reason' => $o->reason, 'expiresAt' => $o->expires_at?->toDateString(), 'inForce' => $o->isInForce()]),
                'usage' => app(Entitlements::class)->summary(),
                'invoices' => SaasInvoice::query()->orderByDesc('created_at')->limit(100)->get()->map(fn (SaasInvoice $i) => BillingController::invoiceRow($i)),
                'history' => SubscriptionEvent::query()->orderByDesc('occurred_at')->limit(50)->get()
                    ->map(fn (SubscriptionEvent $e) => ['type' => $e->type, 'from' => $e->from_status, 'to' => $e->to_status, 'data' => $e->data, 'at' => $e->occurred_at->toIso8601String()]),
            ];
        });

        return Inertia::render('admin/billing/academy', [
            ...$props,
            'plans' => Plan::query()->orderBy('sort_order')->get(['id', 'code', 'name', 'status']),
            'entitlementKeys' => array_keys(config('m3een.entitlements')),
            'can' => [
                'billing' => Gate::allows('platform.billing.manage'),
                'terms' => Gate::allows('platform.overrides.manage'),
            ],
        ]);
    }

    public function terms(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeTerms();
        $data = $request->validate([
            'plan_id' => ['required', 'uuid', Rule::exists('plans', 'id')],
            'kind' => ['required', Rule::in(['self_serve', 'manual', 'enterprise'])],
            'interval' => ['nullable', Rule::in(['month', 'year'])],
            'price_override_minor' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'contract_reference' => ['nullable', 'string', 'max:120'],
            'contract_notes' => ['nullable', 'string', 'max:5000'],
            'auto_renew' => ['boolean'],
        ]);

        $this->inAcademy($request, $tenantId, fn () => $admin->setTerms(Subscription::query()->firstOrFail(), [
            'plan_id' => $data['plan_id'],
            'kind' => $data['kind'],
            'interval' => $data['interval'] ?? null,
            'price_override_minor' => $data['price_override_minor'] ?? null,
            'contract_reference' => $data['contract_reference'] ?? null,
            'contract_notes' => $data['contract_notes'] ?? null,
            'auto_renew' => (bool) ($data['auto_renew'] ?? true),
        ], $request->user()->id));

        return back();
    }

    public function period(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeTerms();
        $data = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after:start'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->inAcademy($request, $tenantId, fn () => $admin->startPeriod(
            Subscription::query()->firstOrFail(),
            CarbonImmutable::parse($data['start'])->startOfDay(),
            CarbonImmutable::parse($data['end'])->endOfDay(),
            $data['reason'],
            $request->user()->id,
        ));

        return back();
    }

    public function trial(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeTerms();
        $data = $request->validate(['until' => ['required', 'date', 'after:today']]);

        $this->inAcademy($request, $tenantId, fn () => $admin->extendTrial(Subscription::query()->firstOrFail(), CarbonImmutable::parse($data['until'])->endOfDay(), $request->user()->id));

        return back();
    }

    public function lock(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeTerms();
        $data = $request->validate(['locked' => ['required', 'boolean'], 'reason' => ['required_if:locked,true', 'nullable', 'string', 'max:500']]);

        $this->inAcademy($request, $tenantId, function () use ($admin, $data, $request) {
            $subscription = Subscription::query()->firstOrFail();
            $data['locked']
                ? $admin->lock($subscription, (string) $data['reason'], $request->user()->id)
                : $admin->unlock($subscription, $request->user()->id);
        });

        return back();
    }

    public function override(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeTerms();
        $data = $request->validate([
            'key' => ['required', Rule::in(array_keys(config('m3een.entitlements')))],
            'unlimited' => ['boolean'],
            'value' => ['nullable', 'required_unless:unlimited,true', 'integer', 'min:0', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $this->inAcademy($request, $tenantId, fn () => $admin->setOverride(
            $data['key'],
            ($data['unlimited'] ?? false) ? null : (int) $data['value'],
            $data['reason'],
            isset($data['expires_at']) ? CarbonImmutable::parse($data['expires_at'])->endOfDay() : null,
            $request->user()->id,
        ));

        return back();
    }

    public function removeOverride(Request $request, string $tenantId, string $override, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeTerms();
        $this->inAcademy($request, $tenantId, fn () => $admin->removeOverride(EntitlementOverride::query()->findOrFail($override)));

        return back();
    }

    public function issueInvoice(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeBilling();
        $data = $request->validate([
            'purpose' => ['required', Rule::in(['new_period', 'renewal', 'service'])],
            'plan_id' => ['required_unless:purpose,service', 'nullable', 'uuid', Rule::exists('plans', 'id')],
            'interval' => ['required_unless:purpose,service', 'nullable', Rule::in(['month', 'year'])],
            'period_start' => ['nullable', 'date'],
            'lines' => ['required_if:purpose,service', 'array', 'max:20'],
            'lines.*.description' => ['required', 'string', 'max:200'],
            'lines.*.amount_minor' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'due_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $invoice = [
            'purpose' => (string) $data['purpose'],
            'plan_id' => $data['plan_id'] ?? null,
            'interval' => $data['interval'] ?? null,
            'period_start' => $data['period_start'] ?? null,
            'lines' => array_values(array_map(fn (array $line) => [
                'description' => (string) $line['description'],
                'amount_minor' => (int) $line['amount_minor'],
                'quantity' => (int) ($line['quantity'] ?? 1),
            ], $data['lines'] ?? [])),
            'due_at' => (string) $data['due_at'],
            'notes' => $data['notes'] ?? null,
        ];

        $this->inAcademy($request, $tenantId, fn () => $admin->issueInvoice(Subscription::query()->firstOrFail(), $invoice, $request->user()->id));

        return back();
    }

    public function recordPayment(Request $request, string $tenantId, string $invoice, BillingPayments $payments): RedirectResponse
    {
        $this->authorizeBilling();
        $data = $request->validate([
            'method' => ['required', Rule::in(['bank_transfer', 'cash'])],
            'reference' => ['required', 'string', 'max:120'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'received_at' => ['required', 'date', 'before_or_equal:now'],
        ]);

        $this->inAcademy($request, $tenantId, fn () => $payments->recordManual(
            SaasInvoice::query()->findOrFail($invoice),
            $data['method'],
            $data['reference'],
            (int) $data['amount_minor'],
            CarbonImmutable::parse($data['received_at']),
            $request->user()->id,
        ));

        return back();
    }

    public function voidInvoice(Request $request, string $tenantId, string $invoice, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeBilling();
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->inAcademy($request, $tenantId, fn () => $admin->voidInvoice(SaasInvoice::query()->findOrFail($invoice), $data['reason'], $request->user()->id));

        return back();
    }

    public function review(Request $request, string $tenantId, string $invoice, BillingAdmin $admin): RedirectResponse
    {
        $this->authorizeBilling();
        $data = $request->validate(['note' => ['required', 'string', 'max:500']]);
        $this->inAcademy($request, $tenantId, fn () => $admin->clearReview(SaasInvoice::query()->findOrFail($invoice), $data['note'], $request->user()->id));

        return back();
    }

    public function refund(Request $request, string $tenantId, string $invoice, BillingPayments $payments): RedirectResponse
    {
        $this->authorizeBilling();
        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'memo' => ['required', 'string', 'max:300'],
        ]);
        $this->inAcademy($request, $tenantId, fn () => $payments->recordRefund(SaasInvoice::query()->findOrFail($invoice), (int) $data['amount_minor'], $data['memo'], $request->user()->id));

        return back();
    }

    /**
     * Runs the callback inside the academy's scope. The academy must
     * exist (an unknown id is a 404 like any other).
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    private function inAcademy(Request $request, string $tenantId, Closure $callback): mixed
    {
        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $tenant->exists = true;

        return $this->scope->run($tenant, function () use ($tenant, $callback) {
            $found = Tenant::query()->whereKey($tenant->id)->first();
            abort_if($found === null, 404);
            $tenant->setRawAttributes($found->getAttributes(), true);

            return $callback($tenant);
        }, $request->user()->id);
    }

    private function authorizeView(): void
    {
        abort_unless(Gate::any(['platform.billing.view', 'platform.billing.manage', 'platform.overrides.manage']), 403);
    }

    private function authorizeBilling(): void
    {
        abort_unless(Gate::allows('platform.billing.manage'), 403);
    }

    private function authorizeTerms(): void
    {
        abort_unless(Gate::allows('platform.overrides.manage'), 403);
    }
}
