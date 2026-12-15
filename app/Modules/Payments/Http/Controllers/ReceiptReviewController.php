<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Services\ManualTransfers;
use App\Modules\Payments\Services\OrderAccess;
use App\Modules\Payments\Services\OrderPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The receipt review queue for manual transfers. Staff who may see orders
 * see the receipts of the orders they may see (orders.view / orders.manage,
 * all or their branch); only orders.manage approves or rejects.
 */
class ReceiptReviewController extends Controller
{
    public function __construct(private readonly OrderAccess $access) {}

    public function index(Request $request): Response
    {
        $me = $this->access->me($request->user()->id);
        abort_unless($me !== null && $this->access->isStaff($me), 403);

        $filters = $request->validate(['status' => ['nullable', Rule::in([...PaymentReceipt::STATUSES, 'all'])]]);
        $status = $filters['status'] ?? PaymentReceipt::SUBMITTED;

        $orderIds = $this->access->scopeStaffList(Order::query(), $me)->select('id');

        $receipts = PaymentReceipt::query()
            ->whereIn('order_id', $orderIds)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['order.items', 'order.student.user:id,name,email', 'reviewer.user:id,name'])
            ->when($status === PaymentReceipt::SUBMITTED, fn ($q) => $q->oldest(), fn ($q) => $q->latest('reviewed_at'))
            ->limit(200)
            ->get();

        return Inertia::render('manage/payments/receipts', [
            'status' => $status,
            'waiting' => PaymentReceipt::query()->whereIn('order_id', $orderIds)->where('status', PaymentReceipt::SUBMITTED)->count(),
            'receipts' => $receipts->map(fn (PaymentReceipt $r) => [
                ...OrderPresenter::receipt($r),
                'order' => [
                    ...OrderPresenter::summary($r->order),
                    'student' => $r->order->student?->user?->only(['name', 'email']),
                ],
                'reviewer' => $r->reviewer?->user?->name,
                'can_review' => $r->isOpen() && $this->access->canManage($me, $r->order),
            ])->values(),
        ]);
    }

    public function approve(Request $request, string $receipt, ManualTransfers $transfers): RedirectResponse
    {
        [$record, $me] = $this->reviewable($request, $receipt);
        $transfers->approve($record, $me);

        return back()->with('status', 'receipt-approved');
    }

    public function reject(Request $request, string $receipt, ManualTransfers $transfers): RedirectResponse
    {
        [$record, $me] = $this->reviewable($request, $receipt);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $transfers->reject($record, $me, $data['reason']);

        return back()->with('status', 'receipt-rejected');
    }

    public function file(Request $request, string $receipt): StreamedResponse
    {
        $record = PaymentReceipt::query()->whereKey($receipt)->firstOrFail();
        $order = Order::query()->whereKey($record->order_id)->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($me !== null && $this->access->isStaff($me) && $this->access->canView($me, $order), 404);

        return ReceiptFile::download($record);
    }

    /** @return array{0: PaymentReceipt, 1: Membership} */
    private function reviewable(Request $request, string $receipt): array
    {
        $record = PaymentReceipt::query()->whereKey($receipt)->firstOrFail();
        $order = Order::query()->whereKey($record->order_id)->firstOrFail();
        $me = $this->access->me($request->user()->id);
        abort_unless($me !== null && $this->access->canManage($me, $order), 404);

        return [$record, $me];
    }
}
