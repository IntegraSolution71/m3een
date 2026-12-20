<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Gateways\ManualTransferGateway;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Services\CheckoutService;
use App\Modules\Payments\Services\ManualTransfers;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Payments\Services\OrderPresenter;
use App\Modules\Payments\Services\OrderReceipt;
use App\Modules\Payments\Services\Reconciler;
use App\Modules\Payments\Services\RefundService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A student's own orders: the list, one order (with the wait for the
 * gateway's confirmation after paying), paying again, cancelling, and
 * asking for a refund. For a manual-transfer order the page shows the
 * academy's transfer details and takes the receipt upload.
 */
class MyOrdersController extends Controller
{
    public function __construct(private readonly OrderAccess $access) {}

    public function index(Request $request): Response
    {
        $me = $this->access->me($request->user()->id) ?? abort(403);

        return Inertia::render('orders/index', [
            'orders' => Order::query()
                ->where(fn ($q) => $q->where('student_membership_id', $me->id)->orWhere('payer_membership_id', $me->id))
                ->with(['items', 'student.user:id,name'])
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (Order $o) => [
                    ...OrderPresenter::summary($o),
                    'for' => $o->student_membership_id !== $me->id ? $o->student?->user?->name : null,
                ])
                ->values(),
        ]);
    }

    public function show(Request $request, string $order): Response
    {
        $record = $this->own($request, $order);
        $me = $this->access->me($request->user()->id);
        $openRefund = $record->refunds()->whereIn('status', [Refund::REQUESTED, Refund::PROCESSING])->exists();

        return Inertia::render('orders/show', [
            'order' => OrderPresenter::summary($record),
            // A parent paying for a child: whose order it is.
            'forStudent' => $me !== null && $record->student_membership_id !== $me->id ? $record->student()->with('user:id,name')->first()?->user?->name : null,
            'transfer' => $this->transfer($record),
            'refunds' => $record->refunds()->latest()->get()->map(fn (Refund $r) => OrderPresenter::refund($r))->values(),
            'canPay' => $record->isPending() && $record->provider !== ManualTransferGateway::PROVIDER && $record->checkout_url !== null && ($record->expires_at === null || $record->expires_at->isFuture()),
            'canPrint' => OrderReceipt::available($record),
            'canRequestRefund' => $record->refundableMinor() > 0 && ! $openRefund && $this->access->canRequestRefund($me, $record),
        ]);
    }

    /** A printable receipt of a paid order, for the student or the parent who paid. */
    public function printable(Request $request, string $order, TenantContext $context): Response
    {
        $record = $this->own($request, $order);
        abort_unless(OrderReceipt::available($record), 404);

        return Inertia::render('receipt', ['receipt' => OrderReceipt::for($record, $context->require())]);
    }

    /**
     * Where the gateway sends the student back. The query string is not
     * trusted: the order's state comes from a server-side query to the
     * gateway (or from its webhook, whichever is first).
     */
    public function returned(Request $request, string $order, Reconciler $reconciler): RedirectResponse
    {
        $record = $this->own($request, $order);
        $this->check($record, $reconciler);

        return redirect()->route('orders.show', $record->id);
    }

    /** Polled by the order page while it waits for the gateway. */
    public function refresh(Request $request, string $order, Reconciler $reconciler): RedirectResponse
    {
        $record = $this->own($request, $order);
        $this->check($record, $reconciler);

        return back();
    }

    public function pay(Request $request, string $order): HttpResponse
    {
        $record = $this->own($request, $order);
        abort_unless($record->isPending() && $record->checkout_url !== null, 409);

        return Inertia::location((string) $record->checkout_url);
    }

    public function cancel(Request $request, string $order, CheckoutService $checkout): RedirectResponse
    {
        $record = $this->own($request, $order);
        $checkout->cancel($record);

        return back()->with('status', 'order-cancelled');
    }

    public function requestRefund(Request $request, string $order, RefundService $refunds): RedirectResponse
    {
        $record = $this->own($request, $order);
        $me = $this->access->me($request->user()->id);
        abort_unless($this->access->canRequestRefund($me, $record), 403);

        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        // A student asks for the whole remaining amount; staff decide.
        $refunds->request($record, $record->refundableMinor(), $data['reason'], $me);

        return back()->with('status', 'refund-requested');
    }

    /** The receipt for a manual-transfer order (InstaPay, wallet, bank). */
    public function uploadReceipt(Request $request, string $order, ManualTransfers $transfers): RedirectResponse
    {
        $record = $this->own($request, $order);
        $me = $this->access->me($request->user()->id) ?? abort(403);
        abort_unless($record->provider === ManualTransferGateway::PROVIDER, 404);

        $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.(int) config('m3een.payments.receipt_max_kb', 8192)],
            'method' => ['required', Rule::in(PaymentReceipt::METHODS)],
            'sender_reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $transfers->submit($record, $me, $request->file('receipt'), [
            'method' => $request->string('method')->toString(),
            'sender_reference' => $request->filled('sender_reference') ? $request->string('sender_reference')->toString() : null,
            'note' => $request->filled('note') ? $request->string('note')->toString() : null,
        ]);

        return back()->with('status', 'receipt-submitted');
    }

    /** The student's own uploaded receipt. */
    public function receiptFile(Request $request, string $order, string $receipt): StreamedResponse
    {
        $record = $this->own($request, $order);
        $item = PaymentReceipt::query()->whereKey($receipt)->where('order_id', $record->id)->firstOrFail();

        return ReceiptFile::download($item);
    }

    /** @return array<string, mixed>|null */
    private function transfer(Order $order): ?array
    {
        if ($order->provider !== ManualTransferGateway::PROVIDER) {
            return null;
        }

        $account = $order->gateway_account_id !== null ? GatewayAccount::query()->find($order->gateway_account_id) : null;

        return [
            'details' => $account !== null && $order->isPending() ? ManualTransferGateway::details($account) : null,
            'receipts' => PaymentReceipt::query()->where('order_id', $order->id)->latest()->get()
                ->map(fn (PaymentReceipt $r) => OrderPresenter::receipt($r))->values(),
            'canUpload' => $order->isPending()
                && ($order->expires_at === null || $order->expires_at->isFuture())
                && ! PaymentReceipt::query()->where('order_id', $order->id)->where('status', PaymentReceipt::SUBMITTED)->exists(),
            'methods' => PaymentReceipt::METHODS,
        ];
    }

    private function own(Request $request, string $id): Order
    {
        $me = $this->access->me($request->user()->id) ?? abort(404);

        return Order::query()->whereKey($id)
            ->where(fn ($q) => $q->where('student_membership_id', $me->id)->orWhere('payer_membership_id', $me->id))
            ->firstOrFail();
    }

    private function check(Order $order, Reconciler $reconciler): void
    {
        if (! $order->isPending() || ($order->last_checked_at !== null && $order->last_checked_at->gt(now()->subSeconds(4)))) {
            return;
        }

        try {
            $reconciler->refresh($order);
        } catch (GatewayException) {
            // The webhook or the next reconcile run will catch up.
        }
    }
}
