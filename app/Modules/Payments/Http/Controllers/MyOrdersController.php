<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Services\CheckoutService;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Payments\Services\OrderPresenter;
use App\Modules\Payments\Services\Reconciler;
use App\Modules\Payments\Services\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * A student's own orders: the list, one order (with the wait for the
 * gateway's confirmation after paying), paying again, cancelling, and
 * asking for a refund.
 */
class MyOrdersController extends Controller
{
    public function __construct(private readonly OrderAccess $access) {}

    public function index(Request $request): Response
    {
        $me = $this->access->me($request->user()->id) ?? abort(403);

        return Inertia::render('orders/index', [
            'orders' => Order::query()
                ->where('student_membership_id', $me->id)
                ->with('items')
                ->latest()
                ->limit(200)
                ->get()
                ->map(fn (Order $o) => OrderPresenter::summary($o))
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
            'refunds' => $record->refunds()->latest()->get()->map(fn (Refund $r) => OrderPresenter::refund($r))->values(),
            'canPay' => $record->isPending() && $record->checkout_url !== null && ($record->expires_at === null || $record->expires_at->isFuture()),
            'canRequestRefund' => $record->refundableMinor() > 0 && ! $openRefund && $this->access->canRequestRefund($me, $record),
        ]);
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

    private function own(Request $request, string $id): Order
    {
        $me = $this->access->me($request->user()->id) ?? abort(404);

        return Order::query()->whereKey($id)->where('student_membership_id', $me->id)->firstOrFail();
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
