<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Stripe, with the academy's own Stripe account (where the academy is
 * eligible for one). Checkout is a Stripe-hosted Checkout Session.
 *
 * Webhook signature: the Stripe-Signature header carries t= and one or
 * more v1= entries; v1 is HMAC-SHA256 of "{t}.{raw body}" with the
 * endpoint's signing secret (whsec_...); only v1 counts; timestamps older
 * than 5 minutes are refused.
 * [Source: docs.stripe.com/webhooks "Verify webhook signatures manually"]
 *
 * Endpoints (form-encoded, Bearer secret key):
 *   POST /v1/checkout/sessions, GET /v1/checkout/sessions/{id}?expand[]=payment_intent.latest_charge.balance_transaction,
 *   POST /v1/refunds, GET /v1/balance (credential check)
 * [Memory: standard Stripe API v1; field names checked only against memory]
 */
class StripeGateway implements PaymentGateway
{
    private const int TOLERANCE_SECONDS = 300;

    public function provider(): string
    {
        return 'stripe';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'secret' => true, 'required' => true, 'hint' => 'A restricted key with Checkout Sessions, Refunds and Balance access is enough.'],
        ];
    }

    public function usesWebhookSecret(): bool
    {
        return true;
    }

    public function currencies(GatewayAccount $account): array
    {
        return ['EGP', 'USD', 'EUR', 'GBP', 'SAR', 'AED', 'KWD', 'QAR'];
    }

    public function verifyAccount(GatewayAccount $account): ?string
    {
        $response = $this->send(fn () => $this->http($account)->get('/v1/balance'));
        $live = $response->json('livemode');

        if (is_bool($live) && $live !== $account->isLive()) {
            throw new GatewayException(__('This key is for the other mode (test or live) than the one chosen.'));
        }

        return null;
    }

    public function createCheckout(GatewayAccount $account, Order $order, CheckoutRequest $request): CheckoutSession
    {
        $response = $this->send(fn () => $this->http($account)->asForm()->post('/v1/checkout/sessions', [
            'mode' => 'payment',
            'client_reference_id' => $order->number,
            'customer_email' => $request->customerEmail,
            'locale' => $request->locale === 'ar' ? 'auto' : 'en',
            'success_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
            'expires_at' => ($order->expires_at ?? now()->addDay())->min(now()->addHours(23))->getTimestamp(),
            'metadata' => ['order' => $order->number],
            'payment_intent_data' => ['metadata' => ['order' => $order->number]],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($order->currency),
                    'unit_amount' => $order->total_minor,
                    'product_data' => ['name' => mb_substr($request->description, 0, 250)],
                ],
            ]],
        ]));

        $url = $response->json('url');
        $id = $response->json('id');

        if (! is_string($url) || ! is_string($id)) {
            throw new GatewayException(__('Stripe did not return a checkout.'));
        }

        return new CheckoutSession($url, $id);
    }

    public function parseWebhook(GatewayAccount $account, string $rawBody, array $headers, array $query): ?GatewayEvent
    {
        if (! self::validSignature((string) $account->webhook_secret_enc, $headers['stripe-signature'] ?? null, $rawBody)) {
            throw new InvalidSignature('Invalid Stripe signature.');
        }

        $event = json_decode($rawBody, true);
        if (! is_array($event) || ! is_string($event['id'] ?? null)) {
            return null;
        }

        $type = (string) ($event['type'] ?? '');
        $object = (array) ($event['data']['object'] ?? []);

        return match ($type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'checkout.session.expired' => new GatewayEvent(
                eventId: $event['id'],
                eventType: $type,
                kind: GatewayEvent::PAYMENT,
                orderNumber: isset($object['client_reference_id']) ? (string) $object['client_reference_id'] : null,
                gatewayRef: isset($object['id']) ? (string) $object['id'] : null,
                payment: $this->sessionStatus($object, $type),
                payload: ['id' => $event['id'], 'type' => $type, 'object' => $this->trimSession($object)],
            ),
            'charge.refunded' => new GatewayEvent(
                eventId: $event['id'],
                eventType: $type,
                kind: GatewayEvent::REFUND,
                orderNumber: isset($object['metadata']['order']) ? (string) $object['metadata']['order'] : null,
                gatewayRef: null,
                payment: new PaymentStatus(PaymentStatus::PAID, transactionRef: isset($object['payment_intent']) ? (string) $object['payment_intent'] : null),
                refundRef: isset($object['refunds']['data'][0]['id']) ? (string) $object['refunds']['data'][0]['id'] : null,
                payload: ['id' => $event['id'], 'type' => $type, 'charge' => $object['id'] ?? null, 'amount_refunded' => $object['amount_refunded'] ?? null],
            ),
            default => null,
        };
    }

    public function fetchPayment(GatewayAccount $account, Order $order): PaymentStatus
    {
        if ($order->gateway_ref === null) {
            return PaymentStatus::pending();
        }

        $response = $this->send(fn () => $this->http($account)->get('/v1/checkout/sessions/'.rawurlencode($order->gateway_ref), [
            'expand' => ['payment_intent.latest_charge.balance_transaction'],
        ]));

        return $this->sessionStatus((array) $response->json(), null);
    }

    public function refund(GatewayAccount $account, PaymentTransaction $charge, Refund $refund): RefundResult
    {
        $response = $this->send(fn () => $this->http($account)->asForm()->post('/v1/refunds', [
            'payment_intent' => $charge->gateway_ref,
            'amount' => $refund->amount_minor,
            'metadata' => ['order' => $charge->order?->number, 'refund' => $refund->id],
        ]));

        $status = (string) $response->json('status');

        return new RefundResult(
            status: match ($status) {
                'succeeded' => 'succeeded',
                'pending', 'requires_action' => 'pending',
                default => 'failed',
            },
            gatewayRef: $response->json('id'),
            failureReason: in_array($status, ['succeeded', 'pending', 'requires_action'], true) ? null : (string) ($response->json('failure_reason') ?? $status),
            raw: ['id' => $response->json('id'), 'status' => $status, 'amount' => $response->json('amount')],
        );
    }

    public static function validSignature(string $secret, ?string $header, string $payload, ?int $now = null): bool
    {
        if ($secret === '' || $header === null || $header === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || ! ctype_digit($timestamp) || $signatures === []) {
            return false;
        }

        if (abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public static function sign(string $secret, string $payload, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }

    /** @param  array<string, mixed>  $session */
    private function sessionStatus(array $session, ?string $eventType): PaymentStatus
    {
        $paymentStatus = $session['payment_status'] ?? null;
        $intent = $session['payment_intent'] ?? null;
        $intentId = is_array($intent) ? ($intent['id'] ?? null) : $intent;
        $fee = is_array($intent) ? ($intent['latest_charge']['balance_transaction']['fee'] ?? null) : null;

        $status = match (true) {
            $paymentStatus === 'paid' || $paymentStatus === 'no_payment_required' => PaymentStatus::PAID,
            $eventType === 'checkout.session.async_payment_failed', $eventType === 'checkout.session.expired', ($session['status'] ?? null) === 'expired' => PaymentStatus::FAILED,
            default => PaymentStatus::PENDING,
        };

        return new PaymentStatus(
            status: $status,
            transactionRef: is_string($intentId) ? $intentId : null,
            amountMinor: isset($session['amount_total']) ? (int) $session['amount_total'] : null,
            currency: isset($session['currency']) ? strtoupper((string) $session['currency']) : null,
            feeMinor: is_int($fee) ? $fee : null,
            paymentMethod: 'card',
            failureReason: $status === PaymentStatus::FAILED ? ($eventType ?? 'expired') : null,
            raw: $this->trimSession($session),
            final: $status === PaymentStatus::FAILED,
        );
    }

    /**
     * @param  array<string, mixed>  $session
     * @return array<string, mixed>
     */
    private function trimSession(array $session): array
    {
        return array_intersect_key($session, array_flip(['id', 'status', 'payment_status', 'amount_total', 'currency', 'client_reference_id', 'livemode']));
    }

    private function http(GatewayAccount $account): PendingRequest
    {
        return Http::baseUrl((string) config('m3een.payments.stripe.api_url'))
            ->withToken($account->credential('secret_key'))
            ->acceptJson()
            ->timeout(20);
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new GatewayException(__('Could not reach :provider. Please try again.', ['provider' => 'Stripe']));
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new GatewayException(__(':provider refused the credentials.', ['provider' => 'Stripe']));
        }

        if ($response->failed()) {
            $detail = $response->json('error.message');
            throw new GatewayException(__(':provider answered with an error: :detail', ['provider' => 'Stripe', 'detail' => is_string($detail) ? mb_substr($detail, 0, 200) : $response->status()]));
        }

        return $response;
    }
}
