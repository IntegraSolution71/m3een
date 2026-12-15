<?php

namespace App\Modules\Payments\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Integrations\Services\WebhookPayloads;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\ReconciliationIssue;
use Illuminate\Support\Facades\DB;

/**
 * The one place an order's payment is recorded. Callers have already
 * proven the information came from the gateway: a webhook whose signature
 * was checked, or a server-side status query with the academy's keys.
 * Nothing the browser sends ever reaches this class.
 *
 * Idempotent: a gateway transaction is stored once (unique key), so a
 * repeated webhook, a retry and the return page racing each other all end
 * with one payment, one set of ledger rows and one enrollment.
 */
class PaymentRecorder
{
    public function __construct(
        private readonly Ledger $ledger,
        private readonly Fulfilment $fulfilment,
        private readonly CommissionPolicy $commission,
        private readonly Notifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  string  $confirmedBy  webhook or query
     * @return bool whether anything changed
     */
    public function apply(Order $order, PaymentStatus $status, string $confirmedBy): bool
    {
        return DB::transaction(function () use ($order, $status, $confirmedBy) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $changed = match ($status->status) {
                PaymentStatus::PAID => $this->paid($locked, $status, $confirmedBy),
                PaymentStatus::FAILED => $this->failed($locked, $status, $confirmedBy),
                default => false,
            };

            $locked->forceFill(['last_checked_at' => now()])->saveQuietly();
            $order->setRawAttributes($locked->getAttributes(), true);

            return $changed;
        });
    }

    private function paid(Order $order, PaymentStatus $status, string $confirmedBy): bool
    {
        $ref = $status->transactionRef ?? $order->gateway_ref;
        if ($ref === null || $order->provider === null) {
            return false;
        }

        $existing = PaymentTransaction::query()
            ->where('provider', $order->provider)
            ->where('type', 'charge')
            ->where('gateway_ref', $ref)
            ->first();

        if ($existing?->status === 'succeeded') {
            return false;
        }

        // The gateway must have taken exactly what the order asked for.
        $amount = $status->amountMinor ?? $order->total_minor;
        $currency = strtoupper($status->currency ?? $order->currency);

        if ($currency !== $order->currency) {
            $this->issue($order, 'currency_mismatch', $order->currency, $currency, $ref);

            return true;
        }

        if ($amount !== $order->total_minor) {
            $this->issue($order, 'amount_mismatch', (string) $order->total_minor, (string) $amount, $ref);

            return true;
        }

        $charge = $existing ?? new PaymentTransaction;
        $charge->fill([
            'order_id' => $order->id,
            'gateway_account_id' => $order->gateway_account_id,
            'provider' => $order->provider,
            'type' => 'charge',
            'gateway_ref' => $ref,
            'amount_minor' => $amount,
            'fee_minor' => $status->feeMinor,
            'currency' => $currency,
            'status' => 'succeeded',
            'confirmed_by' => $confirmedBy,
            'payment_method' => $status->paymentMethod,
            'raw' => $status->raw,
            'occurred_at' => now(),
        ])->save();

        // Paid twice (two tabs, two gateways): the money is real and is
        // booked, the student is not enrolled twice, and finance is told
        // so they can refund the extra payment.
        if ($order->wasPaid()) {
            $order->forceFill(['paid_minor' => $order->paid_minor + $amount])->save();
            $this->ledger->sale($order, $charge);
            $this->issue($order, 'duplicate_payment', null, $ref, $ref);

            return true;
        }

        if (! $order->isPending()) {
            // Paid after it was marked failed, cancelled or expired (a late
            // Fawry outlet payment): the student still gets the course.
            $this->issue($order, 'paid_after_close', $order->status, 'paid', $ref);
        }

        $order->forceFill([
            'status' => Order::PAID,
            'paid_minor' => $amount,
            'paid_at' => now(),
            'failure_reason' => null,
            'commission_minor' => max(0, $this->commission->commissionFor($order)),
        ])->save();

        $this->ledger->sale($order, $charge);
        $this->fulfilment->fulfil($order);
        $this->audit->record('orders.paid', $order, after: ['transaction' => $charge->id, 'confirmed_by' => $confirmedBy, 'amount_minor' => $amount, 'currency' => $currency]);

        $this->notifier->send(array_values(array_filter([$order->student_membership_id, $order->payer_membership_id])), 'payment_received', [
            'number' => $order->number,
            'amount' => number_format($amount / 100, 2).' '.$currency,
        ], '/orders/'.$order->id);

        app(Webhooks::class)->emit('order.paid', WebhookPayloads::order($order));

        return true;
    }

    private function failed(Order $order, PaymentStatus $status, string $confirmedBy): bool
    {
        $ref = $status->transactionRef;

        if ($ref !== null && $order->provider !== null && ! PaymentTransaction::query()
            ->where('provider', $order->provider)->where('type', 'charge')->where('gateway_ref', $ref)->exists()) {
            PaymentTransaction::query()->create([
                'order_id' => $order->id,
                'gateway_account_id' => $order->gateway_account_id,
                'provider' => $order->provider,
                'type' => 'charge',
                'gateway_ref' => $ref,
                'amount_minor' => $status->amountMinor ?? $order->total_minor,
                'currency' => strtoupper($status->currency ?? $order->currency),
                'status' => 'failed',
                'confirmed_by' => $confirmedBy,
                'payment_method' => $status->paymentMethod,
                'raw' => $status->raw,
                'occurred_at' => now(),
            ]);
        }

        // A failed attempt never undoes a payment. A declined card leaves the
        // order pending (the student can try again on the same checkout);
        // only a final failure (expired, cancelled at the gateway) closes it.
        if (! $order->isPending()) {
            return false;
        }

        $order->forceFill([
            'status' => $status->final ? Order::FAILED : Order::PENDING,
            'failure_reason' => $status->failureReason !== null ? mb_substr($status->failureReason, 0, 300) : null,
        ])->save();

        return true;
    }

    public function issue(Order $order, string $kind, ?string $expected, ?string $actual, ?string $ref): void
    {
        $open = ReconciliationIssue::query()->where('order_id', $order->id)->where('kind', $kind)->whereNull('resolved_at')->exists();

        if (! $open) {
            ReconciliationIssue::query()->create([
                'order_id' => $order->id,
                'kind' => $kind,
                'expected' => $expected,
                'actual' => $actual,
                'gateway_ref' => $ref,
                'detected_at' => now(),
            ]);
        }
    }
}
