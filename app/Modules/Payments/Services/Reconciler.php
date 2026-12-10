<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\WebhookEvent;

/**
 * Keeps one academy's payments in step with its gateways, inside that
 * academy's scope:
 *
 *  1. retries webhook events whose processing failed;
 *  2. asks the gateway about orders still pending after a few minutes
 *     (a lost webhook), and expires the ones past their time;
 *  3. with $verifyPaid, asks again about orders paid in the last two days
 *     and flags any the gateway no longer reports as paid.
 */
class Reconciler
{
    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly PaymentRecorder $recorder,
        private readonly WebhookProcessor $webhooks,
    ) {}

    /** Asks the gateway about one order now (return page, staff "check"). */
    public function refresh(Order $order): Order
    {
        $account = $order->gateway_account_id !== null ? GatewayAccount::query()->find($order->gateway_account_id) : null;

        if ($account === null || $order->provider === null || ! $this->gateways->has($order->provider)) {
            return $order;
        }

        $status = $this->gateways->get($order->provider)->fetchPayment($account, $order);
        $this->recorder->apply($order, $status, 'query');

        return $order->refresh();
    }

    /** @return array{events: int, checked: int, expired: int, flagged: int} */
    public function run(bool $verifyPaid = false): array
    {
        $result = ['events' => 0, 'checked' => 0, 'expired' => 0, 'flagged' => 0];
        $max = (int) config('m3een.payments.webhook_max_attempts', 8);

        WebhookEvent::query()
            ->whereIn('status', ['received', 'failed'])
            ->where('attempts', '<', $max)
            ->orderBy('created_at')
            ->limit(200)
            ->get()
            ->each(function (WebhookEvent $event) use (&$result) {
                $this->webhooks->process($event);
                $result['events']++;
            });

        Order::query()
            ->where('status', Order::PENDING)
            ->where('created_at', '<', now()->subMinutes((int) config('m3een.payments.recheck_after_minutes', 10)))
            ->orderBy('created_at')
            ->limit(200)
            ->get()
            ->each(function (Order $order) use (&$result) {
                try {
                    $order = $this->refresh($order);
                    $result['checked']++;
                } catch (GatewayException) {
                    // Try again on the next run.
                }

                if ($order->isPending() && $order->expires_at !== null && $order->expires_at->isPast()) {
                    $order->forceFill(['status' => Order::EXPIRED])->save();
                    $result['expired']++;
                }
            });

        if ($verifyPaid) {
            Order::query()
                ->where('status', Order::PAID)
                ->where('paid_at', '>', now()->subDays(2))
                ->limit(500)
                ->get()
                ->each(function (Order $order) use (&$result) {
                    $account = $order->gateway_account_id !== null ? GatewayAccount::query()->find($order->gateway_account_id) : null;
                    if ($account === null || ! $this->gateways->has((string) $order->provider)) {
                        return;
                    }

                    try {
                        $status = $this->gateways->get((string) $order->provider)->fetchPayment($account, $order);
                    } catch (GatewayException) {
                        return;
                    }

                    if ($status->status !== PaymentStatus::PAID) {
                        $this->recorder->issue($order, 'status_mismatch', 'paid', $status->status, $status->transactionRef);
                        $result['flagged']++;
                    } elseif ($status->amountMinor !== null && $status->amountMinor !== $order->paid_minor) {
                        $this->recorder->issue($order, 'amount_mismatch', (string) $order->paid_minor, (string) $status->amountMinor, $status->transactionRef);
                        $result['flagged']++;
                    }
                });
        }

        return $result;
    }
}
