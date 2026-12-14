<?php

namespace App\Modules\Payments\Services;

use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Membership;
use App\Modules\Integrations\Services\WebhookPayloads;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Refunds go back through the gateway account the order was paid to.
 * A student or staff member with refunds.request asks; someone with
 * refunds.approve approves (the gateway is called then) or rejects.
 * The refund is complete when the gateway confirms it, in its answer or
 * by webhook; only then is the ledger written and access removed.
 */
class RefundService
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly Ledger $ledger,
        private readonly Fulfilment $fulfilment,
        private readonly Notifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    public function request(Order $order, int $amountMinor, string $reason, ?Membership $by, bool $revokeAccess = true): Refund
    {
        return DB::transaction(function () use ($order, $amountMinor, $reason, $by, $revokeAccess) {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->wasPaid() || $locked->refundableMinor() <= 0) {
                throw ValidationException::withMessages(['amount' => __('This order has nothing left to refund.')]);
            }

            if (Refund::query()->where('order_id', $locked->id)->whereIn('status', [Refund::REQUESTED, Refund::PROCESSING])->exists()) {
                throw ValidationException::withMessages(['amount' => __('A refund for this order is already open.')]);
            }

            if ($amountMinor < 1 || $amountMinor > $locked->refundableMinor()) {
                throw ValidationException::withMessages(['amount' => __('The amount must be between 0.01 and :max.', ['max' => number_format($locked->refundableMinor() / 100, 2)])]);
            }

            return Refund::query()->create([
                'order_id' => $locked->id,
                'amount_minor' => $amountMinor,
                'currency' => $locked->currency,
                'reason' => mb_substr($reason, 0, 500),
                'status' => Refund::REQUESTED,
                'revoke_access' => $revokeAccess,
                'requested_by' => $by?->id,
            ]);
        });
    }

    /** Approves and sends the refund to the gateway. */
    public function approve(Refund $refund, Membership $by, ?string $note = null): Refund
    {
        $refund = DB::transaction(function () use ($refund, $by, $note) {
            /** @var Refund $locked */
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Refund::REQUESTED) {
                throw ValidationException::withMessages(['refund' => __('This refund was already decided.')]);
            }

            $locked->forceFill([
                'status' => Refund::PROCESSING,
                'decided_by' => $by->id,
                'decided_at' => now(),
                'decision_note' => $note !== null ? mb_substr($note, 0, 500) : null,
            ])->save();

            return $locked;
        });

        $order = $refund->order()->firstOrFail();
        $charge = PaymentTransaction::query()
            ->where('order_id', $order->id)
            ->where('type', 'charge')
            ->where('status', 'succeeded')
            ->orderBy('occurred_at')
            ->first();
        $account = $order->gateway_account_id !== null ? GatewayAccount::query()->find($order->gateway_account_id) : null;

        if ($charge === null || $account === null) {
            return $this->fail($refund, __('The gateway account this order was paid to is no longer connected.'));
        }

        try {
            $result = $this->gateways->get($account->provider)->refund($account, $charge, $refund);
        } catch (GatewayException $e) {
            return $this->fail($refund, $e->getMessage());
        }

        return match ($result->status) {
            'succeeded' => $this->complete($refund, $result->gatewayRef ?? 'refund:'.$refund->id, 'api', $result->raw),
            'pending' => tap($refund, fn (Refund $r) => $r->forceFill(['gateway_ref' => $result->gatewayRef])->save()),
            default => $this->fail($refund, $result->failureReason ?? __('The gateway refused the refund.')),
        };
    }

    public function reject(Refund $refund, Membership $by, ?string $note): Refund
    {
        if ($refund->status !== Refund::REQUESTED) {
            throw ValidationException::withMessages(['refund' => __('This refund was already decided.')]);
        }

        $refund->forceFill([
            'status' => Refund::REJECTED,
            'decided_by' => $by->id,
            'decided_at' => now(),
            'decision_note' => $note !== null ? mb_substr($note, 0, 500) : null,
        ])->save();

        return $refund;
    }

    /** Staff with refunds.approve refund directly: request and approve in one step. */
    public function issue(Order $order, int $amountMinor, string $reason, Membership $by, bool $revokeAccess): Refund
    {
        return $this->approve($this->request($order, $amountMinor, $reason, $by, $revokeAccess), $by);
    }

    /**
     * The gateway confirmed the refund. Idempotent: the refund transaction
     * is unique, and a completed refund is never completed again.
     *
     * @param  array<string, mixed>  $raw
     */
    public function complete(Refund $refund, string $gatewayRef, string $confirmedBy, array $raw = []): Refund
    {
        return DB::transaction(function () use ($refund, $gatewayRef, $confirmedBy, $raw) {
            /** @var Refund $locked */
            $locked = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === Refund::SUCCEEDED) {
                return $locked;
            }

            /** @var Order $order */
            $order = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            $transaction = PaymentTransaction::query()->create([
                'order_id' => $order->id,
                'gateway_account_id' => $order->gateway_account_id,
                'refund_id' => $locked->id,
                'provider' => (string) $order->provider,
                'type' => 'refund',
                'gateway_ref' => $gatewayRef,
                'amount_minor' => $locked->amount_minor,
                'currency' => $locked->currency,
                'status' => 'succeeded',
                'confirmed_by' => $confirmedBy,
                'raw' => $raw,
                'occurred_at' => now(),
            ]);

            $refunded = $order->refunded_minor + $locked->amount_minor;
            $order->forceFill([
                'refunded_minor' => $refunded,
                'status' => $refunded >= $order->paid_minor ? Order::REFUNDED : Order::PARTIALLY_REFUNDED,
            ])->save();

            $locked->forceFill(['status' => Refund::SUCCEEDED, 'gateway_ref' => $gatewayRef, 'completed_at' => now(), 'failure_reason' => null])->save();

            $this->ledger->refund($order, $locked, $transaction);

            if ($locked->revoke_access) {
                $this->fulfilment->revoke($order);
            }

            $this->notifier->send([$order->student_membership_id], 'refund_completed', [
                'number' => $order->number,
                'amount' => number_format($locked->amount_minor / 100, 2).' '.$locked->currency,
            ], '/orders/'.$order->id);

            app(Webhooks::class)->emit('order.refunded', [...WebhookPayloads::order($order->refresh()), 'refund_minor' => $locked->amount_minor]);

            return $locked;
        });
    }

    private function fail(Refund $refund, string $reason): Refund
    {
        $refund->forceFill(['status' => Refund::FAILED, 'failure_reason' => mb_substr($reason, 0, 500)])->save();
        $this->audit->record('refunds.failed', $refund, after: ['reason' => $refund->failure_reason]);

        return $refund;
    }
}
