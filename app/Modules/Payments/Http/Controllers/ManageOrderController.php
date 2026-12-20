<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Models\LedgerEntry;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\ReconciliationIssue;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Models\WebhookEvent;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Payments\Services\OrderPresenter;
use App\Modules\Payments\Services\OrderReceipt;
use App\Modules\Payments\Services\Reconciler;
use App\Modules\Payments\Services\RefundService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Orders for academy staff: the list, one order with its transactions,
 * webhook events, refunds and ledger rows, a server-side check with the
 * gateway, refunds and their approval, and closing reconciliation issues.
 */
class ManageOrderController extends Controller
{
    public function __construct(private readonly OrderAccess $access) {}

    public function index(Request $request): Response
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->isStaff($me), 403);

        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', Order::STATUSES)],
            'provider' => ['nullable', 'in:paymob,fawry,stripe,paypal,manual'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $orders = $this->access->scopeStaffList(Order::query(), $me)
            ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['provider'] ?? null, fn (Builder $q, string $p) => $q->where('provider', $p))
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('number', 'ilike', $like)
                    ->orWhereHas('student.user', fn ($u) => $u->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)));
            })
            ->with(['items', 'student.user:id,name,email'])
            ->latest()
            ->limit(300)
            ->get();

        return Inertia::render('manage/orders/index', [
            'orders' => $orders->map(fn (Order $o) => [
                ...OrderPresenter::summary($o),
                'student' => $o->student?->user?->only(['name', 'email']),
            ])->values(),
            'filters' => (object) array_filter($filters),
            'openRefunds' => Refund::query()->where('status', Refund::REQUESTED)->count(),
            'openIssues' => ReconciliationIssue::query()->whereNull('resolved_at')->count(),
            'canSeeReports' => $this->access->canSeeReports($me),
            'waitingReceipts' => PaymentReceipt::query()
                ->where('status', PaymentReceipt::SUBMITTED)
                ->whereIn('order_id', $this->access->scopeStaffList(Order::query(), $me)->select('id'))
                ->count(),
        ]);
    }

    /** The same printable receipt the student sees, for staff who may view the order. */
    public function printable(Request $request, string $order, TenantContext $context): Response
    {
        $record = Order::query()->whereKey($order)->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->isStaff($me) && $this->access->canView($me, $record), 404);
        abort_unless(OrderReceipt::available($record), 404);

        return Inertia::render('receipt', ['receipt' => OrderReceipt::for($record, $context->require())]);
    }

    public function show(Request $request, string $order): Response
    {
        $record = Order::query()->whereKey($order)->with(['items', 'student.user:id,name,email'])->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->isStaff($me) && $this->access->canView($me, $record), 404);

        return Inertia::render('manage/orders/show', [
            'order' => [
                ...OrderPresenter::summary($record),
                'student' => $record->student?->user?->only(['name', 'email']),
                'gateway_ref' => $record->gateway_ref,
                'commission_minor' => $record->commission_minor,
                'refundable_minor' => $record->refundableMinor(),
                'last_checked_at' => $record->last_checked_at?->toIso8601String(),
                'can_print' => OrderReceipt::available($record),
            ],
            'transactions' => PaymentTransaction::query()->where('order_id', $record->id)->orderBy('occurred_at')->get()
                ->map(fn (PaymentTransaction $t) => OrderPresenter::transaction($t))->values(),
            'refunds' => Refund::query()->where('order_id', $record->id)->latest()->get()
                ->map(fn (Refund $r) => OrderPresenter::refund($r))->values(),
            'events' => WebhookEvent::query()->where('order_id', $record->id)->latest()->limit(50)->get()
                ->map(fn (WebhookEvent $e) => $e->only(['id', 'event_type', 'status', 'attempts', 'last_error']) + ['created_at' => $e->created_at->toIso8601String()])->values(),
            'ledger' => LedgerEntry::query()->where('order_id', $record->id)->orderBy('occurred_at')->get()
                ->map(fn (LedgerEntry $l) => $l->only(['id', 'entry_type', 'amount_minor', 'currency', 'memo']) + ['occurred_at' => $l->occurred_at->toIso8601String()])->values(),
            'issues' => ReconciliationIssue::query()->where('order_id', $record->id)->latest('detected_at')->get()
                ->map(fn (ReconciliationIssue $i) => $i->only(['id', 'kind', 'expected', 'actual', 'gateway_ref', 'resolution_note']) + [
                    'detected_at' => $i->detected_at->toIso8601String(),
                    'resolved_at' => $i->resolved_at?->toIso8601String(),
                ])->values(),
            'can' => [
                'manage' => $this->access->canManage($me, $record),
                'requestRefund' => $this->access->canRequestRefund($me, $record),
                'approveRefund' => $this->access->canApproveRefund($me, $record),
            ],
        ]);
    }

    /** Asks the gateway about the order now. */
    public function check(Request $request, string $order, Reconciler $reconciler): RedirectResponse
    {
        $record = $this->manageable($request, $order);

        try {
            $reconciler->refresh($record);
        } catch (GatewayException $e) {
            return back()->withErrors(['gateway' => $e->getMessage()]);
        }

        return back()->with('status', 'order-checked');
    }

    /** A refund: issued at once by refunds.approve, otherwise requested for approval. */
    public function refund(Request $request, string $order, RefundService $refunds): RedirectResponse
    {
        $record = Order::query()->whereKey($order)->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->isStaff($me) && $this->access->canView($me, $record), 404);
        $approve = $this->access->canApproveRefund($me, $record);
        abort_unless($approve || $this->access->canRequestRefund($me, $record), 403);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'revoke_access' => ['boolean'],
        ]);
        $amount = (int) round(((float) $data['amount']) * 100);
        $revoke = (bool) ($data['revoke_access'] ?? true);

        $refund = $approve
            ? $refunds->issue($record, $amount, $data['reason'], $me, $revoke)
            : $refunds->request($record, $amount, $data['reason'], $me, $revoke);

        return back()->with('status', 'refund-'.$refund->status);
    }

    public function approveRefund(Request $request, string $refund, RefundService $refunds): RedirectResponse
    {
        [$record, $me] = $this->decidable($request, $refund);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $record = $refunds->approve($record, $me, $data['note'] ?? null);

        return back()->with('status', 'refund-'.$record->status);
    }

    public function rejectRefund(Request $request, string $refund, RefundService $refunds): RedirectResponse
    {
        [$record, $me] = $this->decidable($request, $refund);
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);
        $refunds->reject($record, $me, $data['note']);

        return back()->with('status', 'refund-rejected');
    }

    public function resolveIssue(Request $request, string $issue): RedirectResponse
    {
        $record = ReconciliationIssue::query()->whereKey($issue)->whereNull('resolved_at')->firstOrFail();
        $order = Order::query()->whereKey($record->order_id)->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canManage($me, $order), 404);

        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500']]);
        $record->forceFill(['resolved_at' => now(), 'resolved_by' => $me?->id, 'resolution_note' => $data['note']])->save();

        return back()->with('status', 'issue-resolved');
    }

    private function manageable(Request $request, string $order): Order
    {
        $record = Order::query()->whereKey($order)->firstOrFail();
        abort_unless($this->access->canManage($this->access->me($request->user()->id), $record), 404);

        return $record;
    }

    /** @return array{0: Refund, 1: Membership} */
    private function decidable(Request $request, string $refund): array
    {
        $record = Refund::query()->whereKey($refund)->firstOrFail();
        $order = Order::query()->whereKey($record->order_id)->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($me !== null && $this->access->canApproveRefund($me, $order), 404);

        return [$record, $me];
    }
}
