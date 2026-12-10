<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * PayPal, with the academy's own PayPal business account (where its
 * country allows receiving payments). Checkout is a PayPal order the
 * student approves on PayPal; M3een then captures it server-side.
 *
 * Webhook verification: PayPal's verify-webhook-signature API, given the
 * PAYPAL-AUTH-ALGO, PAYPAL-CERT-URL, PAYPAL-TRANSMISSION-ID,
 * PAYPAL-TRANSMISSION-SIG and PAYPAL-TRANSMISSION-TIME headers, the
 * academy's webhook id and the event.
 * [Source: developer.paypal.com blog "PayPal has updated its webhook verification endpoint"]
 *
 * Endpoints [Memory, unverified field details]:
 *   POST /v1/oauth2/token (client credentials), POST /v2/checkout/orders,
 *   GET /v2/checkout/orders/{id}, POST /v2/checkout/orders/{id}/capture,
 *   POST /v2/payments/captures/{id}/refund, POST /v1/notifications/verify-webhook-signature
 *   (verification_status = SUCCESS).
 */
class PayPalGateway implements PaymentGateway
{
    public function provider(): string
    {
        return 'paypal';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'client_id', 'label' => 'Client ID', 'secret' => false, 'required' => true],
            ['key' => 'client_secret', 'label' => 'Client secret', 'secret' => true, 'required' => true],
            ['key' => 'webhook_id', 'label' => 'Webhook ID', 'secret' => false, 'required' => true, 'hint' => 'Shown in the PayPal app after you add the webhook address below.'],
        ];
    }

    public function usesWebhookSecret(): bool
    {
        return false;
    }

    public function currencies(GatewayAccount $account): array
    {
        // PayPal does not settle in EGP.
        return ['USD', 'EUR', 'GBP'];
    }

    public function verifyAccount(GatewayAccount $account): ?string
    {
        Cache::forget($this->tokenKey($account));
        $this->token($account);

        return null;
    }

    public function createCheckout(GatewayAccount $account, Order $order, CheckoutRequest $request): CheckoutSession
    {
        $response = $this->send(fn () => $this->http($account)->withHeaders(['PayPal-Request-Id' => 'm3een-'.$order->id])->post('/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => $order->number,
                'custom_id' => $order->number,
                'invoice_id' => $order->number,
                'description' => mb_substr($request->description, 0, 127),
                'amount' => ['currency_code' => $order->currency, 'value' => Money::decimal($order->total_minor)],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $request->returnUrl,
                'cancel_url' => $request->cancelUrl,
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
                'locale' => $request->locale === 'ar' ? 'ar-EG' : 'en-US',
            ]]],
        ]));

        $approve = collect((array) $response->json('links'))->firstWhere('rel', 'payer-action')['href']
            ?? collect((array) $response->json('links'))->firstWhere('rel', 'approve')['href'] ?? null;
        $id = $response->json('id');

        if (! is_string($approve) || ! is_string($id)) {
            throw new GatewayException(__('PayPal did not return a checkout.'));
        }

        return new CheckoutSession($approve, $id);
    }

    public function parseWebhook(GatewayAccount $account, string $rawBody, array $headers, array $query): ?GatewayEvent
    {
        $event = json_decode($rawBody, true);
        if (! is_array($event) || ! is_string($event['id'] ?? null)) {
            throw new InvalidSignature('Unreadable PayPal event.');
        }

        try {
            $response = $this->send(fn () => $this->http($account)->post('/v1/notifications/verify-webhook-signature', [
                'auth_algo' => $headers['paypal-auth-algo'] ?? '',
                'cert_url' => $headers['paypal-cert-url'] ?? '',
                'transmission_id' => $headers['paypal-transmission-id'] ?? '',
                'transmission_sig' => $headers['paypal-transmission-sig'] ?? '',
                'transmission_time' => $headers['paypal-transmission-time'] ?? '',
                'webhook_id' => $account->credential('webhook_id'),
                'webhook_event' => $event,
            ]));
        } catch (GatewayException) {
            throw new InvalidSignature('PayPal could not verify the event.');
        }

        if ($response->json('verification_status') !== 'SUCCESS') {
            throw new InvalidSignature('Invalid PayPal signature.');
        }

        $type = (string) ($event['event_type'] ?? '');
        $resource = (array) ($event['resource'] ?? []);

        return match ($type) {
            'PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.DENIED', 'PAYMENT.CAPTURE.PENDING' => new GatewayEvent(
                eventId: $event['id'],
                eventType: $type,
                kind: GatewayEvent::PAYMENT,
                orderNumber: isset($resource['custom_id']) ? (string) $resource['custom_id'] : null,
                gatewayRef: isset($resource['supplementary_data']['related_ids']['order_id']) ? (string) $resource['supplementary_data']['related_ids']['order_id'] : null,
                payment: $this->captureStatus($resource),
                payload: ['id' => $event['id'], 'event_type' => $type, 'resource' => $this->trim($resource)],
            ),
            'PAYMENT.CAPTURE.REFUNDED' => new GatewayEvent(
                eventId: $event['id'],
                eventType: $type,
                kind: GatewayEvent::REFUND,
                orderNumber: isset($resource['custom_id']) ? (string) $resource['custom_id'] : null,
                gatewayRef: null,
                payment: new PaymentStatus(PaymentStatus::PAID, transactionRef: isset($resource['id']) ? (string) $resource['id'] : null),
                refundRef: null,
                payload: ['id' => $event['id'], 'event_type' => $type, 'resource' => $this->trim($resource)],
            ),
            default => null,
        };
    }

    /**
     * Reads the PayPal order. An order the student approved but nobody
     * captured yet is captured here: this is the server-side step that
     * actually takes the money.
     */
    public function fetchPayment(GatewayAccount $account, Order $order): PaymentStatus
    {
        if ($order->gateway_ref === null) {
            return PaymentStatus::pending();
        }

        $response = $this->send(fn () => $this->http($account)->get('/v2/checkout/orders/'.rawurlencode($order->gateway_ref)));
        $status = (string) $response->json('status');

        if ($status === 'APPROVED') {
            $response = $this->send(fn () => $this->http($account)
                ->withHeaders(['PayPal-Request-Id' => 'm3een-capture-'.$order->id])
                ->post('/v2/checkout/orders/'.rawurlencode($order->gateway_ref).'/capture', (object) []));
            $status = (string) $response->json('status');
        }

        $capture = (array) ($response->json('purchase_units.0.payments.captures.0') ?? []);

        if ($status === 'COMPLETED' && $capture !== []) {
            return $this->captureStatus($capture);
        }

        return in_array($status, ['VOIDED'], true)
            ? new PaymentStatus(PaymentStatus::FAILED, failureReason: $status, final: true)
            : PaymentStatus::pending(['status' => $status]);
    }

    public function refund(GatewayAccount $account, PaymentTransaction $charge, Refund $refund): RefundResult
    {
        $response = $this->send(fn () => $this->http($account)
            ->withHeaders(['PayPal-Request-Id' => 'm3een-refund-'.$refund->id])
            ->post('/v2/payments/captures/'.rawurlencode($charge->gateway_ref).'/refund', [
                'amount' => ['currency_code' => $refund->currency, 'value' => Money::decimal($refund->amount_minor)],
                'note_to_payer' => mb_substr($refund->reason, 0, 255),
            ]));

        $status = (string) $response->json('status');

        return new RefundResult(
            status: match ($status) {
                'COMPLETED' => 'succeeded',
                'PENDING' => 'pending',
                default => 'failed',
            },
            gatewayRef: $response->json('id'),
            failureReason: in_array($status, ['COMPLETED', 'PENDING'], true) ? null : $status,
            raw: ['id' => $response->json('id'), 'status' => $status],
        );
    }

    /** @param  array<string, mixed>  $capture */
    private function captureStatus(array $capture): PaymentStatus
    {
        $status = match ($capture['status'] ?? null) {
            'COMPLETED' => PaymentStatus::PAID,
            'DECLINED', 'FAILED' => PaymentStatus::FAILED,
            default => PaymentStatus::PENDING,
        };

        return new PaymentStatus(
            status: $status,
            transactionRef: isset($capture['id']) ? (string) $capture['id'] : null,
            amountMinor: Money::minor($capture['amount']['value'] ?? null),
            currency: $capture['amount']['currency_code'] ?? null,
            feeMinor: Money::minor($capture['seller_receivable_breakdown']['paypal_fee']['value'] ?? null),
            paymentMethod: 'paypal',
            failureReason: $status === PaymentStatus::FAILED ? (string) $capture['status'] : null,
            raw: $this->trim($capture),
        );
    }

    /**
     * @param  array<string, mixed>  $resource
     * @return array<string, mixed>
     */
    private function trim(array $resource): array
    {
        return array_intersect_key($resource, array_flip(['id', 'status', 'amount', 'custom_id', 'invoice_id', 'final_capture', 'create_time', 'update_time']));
    }

    private function token(GatewayAccount $account): string
    {
        return Cache::remember($this->tokenKey($account), now()->addMinutes(30), function () use ($account) {
            $response = $this->send(fn () => Http::baseUrl($this->baseUrl($account))
                ->withBasicAuth($account->credential('client_id'), $account->credential('client_secret'))
                ->asForm()->acceptJson()->timeout(20)
                ->post('/v1/oauth2/token', ['grant_type' => 'client_credentials']));

            $token = $response->json('access_token');
            if (! is_string($token) || $token === '') {
                throw new GatewayException(__(':provider refused the credentials.', ['provider' => 'PayPal']));
            }

            return $token;
        });
    }

    private function tokenKey(GatewayAccount $account): string
    {
        return 'paypal-token:'.$account->id.':'.hash('sha256', $account->credential('client_id').$account->credential('client_secret'));
    }

    private function baseUrl(GatewayAccount $account): string
    {
        return (string) ($account->isLive() ? config('m3een.payments.paypal.live_url') : config('m3een.payments.paypal.test_url'));
    }

    private function http(GatewayAccount $account): PendingRequest
    {
        return Http::baseUrl($this->baseUrl($account))->withToken($this->token($account))->acceptJson()->asJson()->timeout(20);
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new GatewayException(__('Could not reach :provider. Please try again.', ['provider' => 'PayPal']));
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new GatewayException(__(':provider refused the credentials.', ['provider' => 'PayPal']));
        }

        if ($response->failed()) {
            $detail = $response->json('message') ?? $response->json('error_description');
            throw new GatewayException(__(':provider answered with an error: :detail', ['provider' => 'PayPal', 'detail' => is_string($detail) ? mb_substr($detail, 0, 200) : $response->status()]));
        }

        return $response;
    }
}
