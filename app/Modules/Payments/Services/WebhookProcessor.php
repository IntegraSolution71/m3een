<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Gateways\GatewayEvent;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Models\WebhookEvent;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Stores verified gateway events once and applies them. Events are kept
 * in a normalised form, so a failed event can be retried later without
 * the original request.
 */
class WebhookProcessor
{
    public function __construct(
        private readonly PaymentRecorder $recorder,
        private readonly RefundService $refunds,
    ) {}

    /** @return array{0: WebhookEvent, 1: bool} the stored event, and whether it is new */
    public function store(GatewayAccount $account, GatewayEvent $event): array
    {
        $existing = WebhookEvent::query()->where('provider', $account->provider)->where('event_id', $event->eventId)->first();
        if ($existing !== null) {
            return [$existing, false];
        }

        $stored = WebhookEvent::query()->create([
            'gateway_account_id' => $account->id,
            'provider' => $account->provider,
            'event_id' => mb_substr($event->eventId, 0, 160),
            'event_type' => mb_substr($event->eventType, 0, 80),
            'payload' => [
                'event' => [
                    'kind' => $event->kind,
                    'order_number' => $event->orderNumber,
                    'gateway_ref' => $event->gatewayRef,
                    'refund_ref' => $event->refundRef,
                    'payment' => [
                        'status' => $event->payment->status,
                        'transaction_ref' => $event->payment->transactionRef,
                        'amount_minor' => $event->payment->amountMinor,
                        'currency' => $event->payment->currency,
                        'fee_minor' => $event->payment->feeMinor,
                        'payment_method' => $event->payment->paymentMethod,
                        'failure_reason' => $event->payment->failureReason,
                        'final' => $event->payment->final,
                    ],
                ],
                'data' => $event->payload,
            ],
        ]);

        return [$stored, true];
    }

    /** Applies a stored event. Failures are kept on the event for a later retry. */
    public function process(WebhookEvent $event): void
    {
        if (in_array($event->status, ['processed', 'ignored'], true)) {
            return;
        }

        try {
            DB::transaction(function () use ($event) {
                $this->apply($event);
            });
        } catch (Throwable $e) {
            report($e);
            $event->forceFill([
                'status' => 'failed',
                'attempts' => $event->attempts + 1,
                'last_error' => mb_substr($e->getMessage(), 0, 500),
            ])->save();
        }
    }

    private function apply(WebhookEvent $event): void
    {
        $data = (array) ($event->payload['event'] ?? []);
        $p = (array) ($data['payment'] ?? []);
        $status = new PaymentStatus(
            status: (string) ($p['status'] ?? PaymentStatus::PENDING),
            transactionRef: $p['transaction_ref'] ?? null,
            amountMinor: isset($p['amount_minor']) ? (int) $p['amount_minor'] : null,
            currency: $p['currency'] ?? null,
            feeMinor: isset($p['fee_minor']) ? (int) $p['fee_minor'] : null,
            paymentMethod: $p['payment_method'] ?? null,
            failureReason: $p['failure_reason'] ?? null,
            raw: (array) ($event->payload['data'] ?? []),
            final: (bool) ($p['final'] ?? false),
        );

        $order = $this->findOrder($event, $data['order_number'] ?? null, $data['gateway_ref'] ?? null);

        if ($order === null) {
            $event->forceFill(['status' => 'ignored', 'attempts' => $event->attempts + 1, 'last_error' => 'No matching order for this gateway account.', 'processed_at' => now()])->save();

            return;
        }

        if (($data['kind'] ?? null) === GatewayEvent::REFUND) {
            $this->applyRefund($order, $data['refund_ref'] ?? null, $event);
        } else {
            $this->recorder->apply($order, $status, 'webhook');
        }

        $event->forceFill(['status' => 'processed', 'order_id' => $order->id, 'attempts' => $event->attempts + 1, 'last_error' => null, 'processed_at' => now()])->save();
    }

    /**
     * Only an order paid through this same gateway account can be touched
     * by its events.
     */
    private function findOrder(WebhookEvent $event, ?string $number, ?string $gatewayRef): ?Order
    {
        $query = Order::query()->where('provider', $event->provider)->where('gateway_account_id', $event->gateway_account_id);

        if ($number !== null && $number !== '') {
            return (clone $query)->where('number', $number)->first();
        }

        if ($gatewayRef !== null && $gatewayRef !== '') {
            return (clone $query)->where(fn ($q) => $q->where('gateway_ref', $gatewayRef)->orWhere('gateway_order_ref', $gatewayRef))->first();
        }

        return null;
    }

    private function applyRefund(Order $order, ?string $refundRef, WebhookEvent $event): void
    {
        $open = Refund::query()
            ->where('order_id', $order->id)
            ->where('status', Refund::PROCESSING)
            ->when($refundRef !== null, fn ($q) => $q->where(fn ($w) => $w->where('gateway_ref', $refundRef)->orWhereNull('gateway_ref')))
            ->first();

        if ($open !== null) {
            $this->refunds->complete($open, $refundRef ?? 'refund:'.$open->id, 'webhook', (array) ($event->payload['data'] ?? []));

            return;
        }

        $known = $refundRef !== null && Refund::query()->where('order_id', $order->id)->where('gateway_ref', $refundRef)->where('status', Refund::SUCCEEDED)->exists();

        if (! $known) {
            // Refunded in the gateway's own dashboard, not through M3een.
            $this->recorder->issue($order, 'refund_mismatch', null, $refundRef ?? $event->event_type, $refundRef);
        }
    }
}
