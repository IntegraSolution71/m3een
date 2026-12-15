<?php

namespace App\Modules\Payments\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Files\Services\TenantFileStore;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Payments\Gateways\ManualTransferGateway;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receipts for manual-transfer orders (InstaPay, wallets, bank).
 *
 *  - submit:  the student uploads a receipt for their pending order; the
 *             order stays open while it waits for review, and staff who
 *             manage that order are told.
 *  - approve: staff saw the money arrive; the payment is recorded through
 *             PaymentRecorder like any gateway payment (ledger, enrollment,
 *             notification, webhook), confirmed_by "staff".
 *  - reject:  with a reason the student sees; they can upload another.
 *
 * Every step locks the order, so two reviewers or two uploads racing each
 * other end with one decision.
 */
class ManualTransfers
{
    public function __construct(
        private readonly TenantFileStore $files,
        private readonly PaymentRecorder $recorder,
        private readonly Authorizer $authorizer,
        private readonly Notifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /** @param  array{method: string, sender_reference?: ?string, note?: ?string}  $data */
    public function submit(Order $order, Membership $student, UploadedFile $file, array $data): PaymentReceipt
    {
        $receipt = DB::transaction(function () use ($order, $student, $file, $data) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->provider !== ManualTransferGateway::PROVIDER) {
                throw ValidationException::withMessages(['receipt' => __('This order is not paid by transfer.')]);
            }
            if (! $locked->isPending() || ($locked->expires_at !== null && $locked->expires_at->isPast())) {
                throw ValidationException::withMessages(['receipt' => __('This order is no longer waiting for payment.')]);
            }
            if (PaymentReceipt::query()->where('order_id', $locked->id)->where('status', PaymentReceipt::SUBMITTED)->exists()) {
                throw ValidationException::withMessages(['receipt' => __('Your receipt is already waiting for review.')]);
            }

            $stored = $this->files->store($file, 'payment_receipt', $student->user_id);

            $receipt = PaymentReceipt::query()->create([
                'order_id' => $locked->id,
                'file_id' => $stored->id,
                'method' => $data['method'],
                'sender_reference' => $this->clean($data['sender_reference'] ?? null, 100),
                'note' => $this->clean($data['note'] ?? null, 500),
                'submitted_by' => $student->id,
            ]);

            // Review can take a while (a weekend, a holiday): the order must
            // not expire under a receipt that is waiting.
            $until = now()->addDays((int) config('m3een.payments.manual_review_days', 14));
            if ($locked->expires_at === null || $locked->expires_at->lt($until)) {
                $locked->forceFill(['expires_at' => $until])->save();
            }

            $this->audit->record('payments.receipt_submitted', $receipt, after: ['order' => $locked->number, 'method' => $receipt->method]);

            return $receipt;
        });

        $this->notifier->send($this->reviewerIds($order), 'receipt_submitted', [
            'number' => $order->number,
            'amount' => number_format($order->total_minor / 100, 2).' '.$order->currency,
        ], '/manage/payments/receipts');

        return $receipt;
    }

    public function approve(PaymentReceipt $receipt, Membership $reviewer): PaymentReceipt
    {
        DB::transaction(function () use ($receipt, $reviewer) {
            /** @var Order $order */
            $order = Order::query()->whereKey($receipt->order_id)->lockForUpdate()->firstOrFail();
            /** @var PaymentReceipt $locked */
            $locked = PaymentReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['receipt' => __('This receipt was already reviewed.')]);
            }

            $locked->forceFill([
                'status' => PaymentReceipt::APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            $this->audit->record('payments.receipt_approved', $locked, after: ['order' => $order->number]);

            // The same path as a gateway's confirmation: one charge (unique
            // reference), the ledger, the enrollment and the student's notice.
            $this->recorder->apply($order, new PaymentStatus(
                status: PaymentStatus::PAID,
                transactionRef: $locked->transactionRef(),
                amountMinor: $order->total_minor,
                currency: $order->currency,
                paymentMethod: $locked->method,
                raw: ['receipt_id' => $locked->id, 'reviewed_by' => $reviewer->id],
            ), 'staff');

            $receipt->setRawAttributes($locked->getAttributes(), true);
        });

        return $receipt;
    }

    public function reject(PaymentReceipt $receipt, Membership $reviewer, string $reason): PaymentReceipt
    {
        $order = DB::transaction(function () use ($receipt, $reviewer, $reason) {
            /** @var Order $order */
            $order = Order::query()->whereKey($receipt->order_id)->lockForUpdate()->firstOrFail();
            /** @var PaymentReceipt $locked */
            $locked = PaymentReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['receipt' => __('This receipt was already reviewed.')]);
            }

            $locked->forceFill([
                'status' => PaymentReceipt::REJECTED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'rejection_reason' => mb_substr(trim($reason), 0, 500),
            ])->save();

            $this->audit->record('payments.receipt_rejected', $locked, after: ['order' => $order->number, 'reason' => $locked->rejection_reason]);
            $receipt->setRawAttributes($locked->getAttributes(), true);

            return $order;
        });

        $this->notifier->send(array_values(array_filter([$order->student_membership_id, $order->payer_membership_id])), 'receipt_rejected', [
            'number' => $order->number,
            'reason' => $receipt->rejection_reason,
        ], '/orders/'.$order->id);

        return $receipt;
    }

    /**
     * Staff who may approve this order's receipt (orders.manage over its
     * branch).
     *
     * @return list<string>
     */
    public function reviewerIds(Order $order): array
    {
        $candidates = DB::table('membership_roles as mr')
            ->join('role_permissions as rp', fn ($j) => $j->on('rp.role_id', '=', 'mr.role_id')->on('rp.tenant_id', '=', 'mr.tenant_id'))
            ->join('memberships as m', fn ($j) => $j->on('m.id', '=', 'mr.membership_id')->on('m.tenant_id', '=', 'mr.tenant_id'))
            ->where('rp.permission_key', 'orders.manage')
            ->where('m.status', Membership::STATUS_ACTIVE)
            ->distinct()
            ->pluck('mr.membership_id')
            ->all();

        return array_values(Membership::query()->whereIn('id', $candidates)->get()
            ->filter(fn (Membership $m) => $this->authorizer->allows($m, 'orders.manage', $order->scope()))
            ->map(fn (Membership $m): string => $m->id)
            ->all());
    }

    private function clean(?string $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
