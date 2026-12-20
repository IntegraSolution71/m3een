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
 * FawryPay (Egypt), with the academy's own merchant code and secure key.
 * Students pay by card, wallet or at a Fawry outlet with a reference
 * number, so an order can stay pending for up to its expiry.
 *
 * Every Fawry message is signed with SHA-256 over fields concatenated
 * with the secure key; there is no separate webhook secret.
 *
 * All endpoints, field names and signature orders below are
 * [Memory, unverified]: Fawry's developer portal could not be read from
 * here. Check them against https://developer.fawrystaging.com and a
 * staging merchant before launch:
 *   POST {base}/fawrypay-api/api/payments/init (Express Checkout) -> payment page URL
 *     signature = sha256(merchantCode + merchantRefNum + customerProfileId + returnUrl
 *                        + itemId + quantity + price(2dp) ... + secureKey)
 *   GET  {base}/ECommerceWeb/Fawry/payments/status/v2?merchantCode&merchantRefNumber&signature
 *     signature = sha256(merchantCode + merchantRefNumber + secureKey)
 *   POST {base}/ECommerceWeb/Fawry/payments/refund {merchantCode, referenceNumber, refundAmount, reason, signature}
 *     signature = sha256(merchantCode + referenceNumber + refundAmount(2dp) + reason + secureKey)
 *   Server notification V2 (JSON POST to orderWebHookUrl):
 *     messageSignature = sha256(fawryRefNumber + merchantRefNumber + paymentAmount(2dp)
 *                        + orderAmount(2dp) + orderStatus + paymentMethod + paymentRefrenceNumber + secureKey)
 */
class FawryGateway implements PaymentGateway
{
    public function provider(): string
    {
        return 'fawry';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'merchant_code', 'label' => 'Merchant code', 'secret' => false, 'required' => true],
            ['key' => 'secure_key', 'label' => 'Secure key', 'secret' => true, 'required' => true],
        ];
    }

    public function usesWebhookSecret(): bool
    {
        return false;
    }

    public function currencies(GatewayAccount $account): array
    {
        return ['EGP'];
    }

    public function verifyAccount(GatewayAccount $account): ?string
    {
        // Fawry has no "who am I" call. A status query for a reference that
        // does not exist must come back as "not found", not as a merchant
        // or signature error. [Memory, unverified status codes]
        $reference = 'M3EEN-CHECK-'.bin2hex(random_bytes(4));
        $response = $this->statusCall($account, $reference);
        $description = strtolower((string) ($response->json('statusDescription') ?? ''));

        if (str_contains($description, 'signature') || str_contains($description, 'merchant')) {
            throw new GatewayException(__(':provider refused the credentials.', ['provider' => 'Fawry']).' '.$response->json('statusDescription'));
        }

        return null;
    }

    public function createCheckout(GatewayAccount $account, Order $order, CheckoutRequest $request): CheckoutSession
    {
        $merchant = $account->credential('merchant_code');
        $profile = $order->student_membership_id;
        $item = ['itemId' => $order->id, 'description' => mb_substr($request->description, 0, 100), 'price' => Money::decimal($order->total_minor), 'quantity' => 1];

        $signature = hash('sha256', $merchant.$order->number.$profile.$request->returnUrl
            .$item['itemId'].$item['quantity'].$item['price'].$account->credential('secure_key'));

        // The init call answers with the checkout address as plain text and
        // refuses `Accept: application/json` with 406 (seen on Fawry staging,
        // 2026-12-20), so this one call accepts anything.
        $response = $this->send(fn () => $this->http($account, accept: '*/*')->post('/fawrypay-api/api/payments/init', [
            'merchantCode' => $merchant,
            'merchantRefNum' => $order->number,
            'customerProfileId' => $profile,
            'customerName' => $request->customerName,
            'customerEmail' => $request->customerEmail,
            'customerMobile' => $request->customerPhone,
            'language' => $request->locale === 'ar' ? 'ar-eg' : 'en-gb',
            'chargeItems' => [$item],
            'returnUrl' => $request->returnUrl,
            'orderWebHookUrl' => $request->webhookUrl,
            'paymentExpiry' => (int) ($order->expires_at?->getTimestampMs() ?? now()->addHours(48)->getTimestampMs()),
            'authCaptureModePayment' => false,
            'signature' => $signature,
        ]));

        $url = trim($response->body(), "\" \n");

        if (! str_starts_with($url, 'https://')) {
            throw new GatewayException(__('Fawry did not return a checkout.'));
        }

        // Fawry's own reference arrives with the first notification.
        return new CheckoutSession($url, $order->number);
    }

    public function parseWebhook(GatewayAccount $account, string $rawBody, array $headers, array $query): ?GatewayEvent
    {
        $body = json_decode($rawBody, true);

        if (! is_array($body) || ! is_string($body['messageSignature'] ?? null)) {
            throw new InvalidSignature('Missing Fawry signature.');
        }

        // Without a secure key the signature would be computable from the
        // public fields alone, so an account with no key accepts nothing.
        $secureKey = $account->credential('secure_key');

        if ($secureKey === '' || ! hash_equals(self::notificationSignature($secureKey, $body), strtolower($body['messageSignature']))) {
            throw new InvalidSignature('Invalid Fawry signature.');
        }

        $orderStatus = strtoupper((string) ($body['orderStatus'] ?? ''));
        $status = $this->statusOf($body);
        $isRefund = in_array($orderStatus, ['REFUNDED', 'PARTIAL_REFUNDED'], true);

        return new GatewayEvent(
            eventId: ($body['fawryRefNumber'] ?? $body['merchantRefNumber'] ?? 'unknown').':'.$orderStatus,
            eventType: $orderStatus,
            kind: $isRefund ? GatewayEvent::REFUND : GatewayEvent::PAYMENT,
            orderNumber: isset($body['merchantRefNumber']) ? (string) $body['merchantRefNumber'] : null,
            gatewayRef: null,
            payment: $isRefund ? new PaymentStatus(PaymentStatus::PAID, transactionRef: (string) ($body['fawryRefNumber'] ?? ''), raw: $status->raw) : $status,
            refundRef: $isRefund ? 'fawry-refund:'.($body['fawryRefNumber'] ?? '') : null,
            payload: $this->sanitize($body),
        );
    }

    public function fetchPayment(GatewayAccount $account, Order $order): PaymentStatus
    {
        $response = $this->statusCall($account, $order->number);

        if (! is_array($response->json()) || ! isset($response->json()['orderStatus'])) {
            return PaymentStatus::pending($this->sanitize((array) $response->json()));
        }

        return $this->statusOf((array) $response->json());
    }

    public function refund(GatewayAccount $account, PaymentTransaction $charge, Refund $refund): RefundResult
    {
        $merchant = $account->credential('merchant_code');
        $amount = Money::decimal($refund->amount_minor);
        $reason = mb_substr($refund->reason, 0, 100);

        $response = $this->send(fn () => $this->http($account)->post('/ECommerceWeb/Fawry/payments/refund', [
            'merchantCode' => $merchant,
            'referenceNumber' => $charge->gateway_ref,
            'refundAmount' => $amount,
            'reason' => $reason,
            'signature' => hash('sha256', $merchant.$charge->gateway_ref.$amount.$reason.$account->credential('secure_key')),
        ]));

        $ok = (string) $response->json('statusCode') === '200';

        return new RefundResult(
            status: $ok ? 'succeeded' : 'failed',
            gatewayRef: 'fawry-refund:'.$charge->gateway_ref,
            failureReason: $ok ? null : (string) ($response->json('statusDescription') ?? __('Fawry refused the refund.')),
            raw: $this->sanitize((array) $response->json()),
        );
    }

    /** @param  array<string, mixed>  $body */
    public static function notificationSignature(string $secureKey, array $body): string
    {
        return hash('sha256', ($body['fawryRefNumber'] ?? '')
            .($body['merchantRefNumber'] ?? '')
            .Money::decimal((int) Money::minor($body['paymentAmount'] ?? 0))
            .Money::decimal((int) Money::minor($body['orderAmount'] ?? 0))
            .($body['orderStatus'] ?? '')
            .($body['paymentMethod'] ?? '')
            .($body['paymentRefrenceNumber'] ?? '')
            .$secureKey);
    }

    /** @param  array<string, mixed>  $data */
    private function statusOf(array $data): PaymentStatus
    {
        $orderStatus = strtoupper((string) ($data['orderStatus'] ?? ''));
        $status = match ($orderStatus) {
            'PAID', 'DELIVERED' => PaymentStatus::PAID,
            'NEW', 'UNPAID', 'PENDING' => PaymentStatus::PENDING,
            'EXPIRED', 'CANCELED', 'CANCELLED', 'FAILED' => PaymentStatus::FAILED,
            default => PaymentStatus::PENDING,
        };

        $fee = isset($data['fawryFees']) ? Money::minor($data['fawryFees']) : null;

        return new PaymentStatus(
            status: $status,
            transactionRef: isset($data['fawryRefNumber']) ? (string) $data['fawryRefNumber'] : null,
            amountMinor: Money::minor($data['paymentAmount'] ?? $data['orderAmount'] ?? null),
            currency: 'EGP',
            feeMinor: $fee,
            paymentMethod: isset($data['paymentMethod']) ? (string) $data['paymentMethod'] : null,
            failureReason: $status === PaymentStatus::FAILED ? $orderStatus : null,
            raw: $this->sanitize($data),
            final: $status === PaymentStatus::FAILED,
        );
    }

    private function statusCall(GatewayAccount $account, string $reference): Response
    {
        $merchant = $account->credential('merchant_code');

        return $this->send(fn () => $this->http($account)->get('/ECommerceWeb/Fawry/payments/status/v2', [
            'merchantCode' => $merchant,
            'merchantRefNumber' => $reference,
            'signature' => hash('sha256', $merchant.$reference.$account->credential('secure_key')),
        ]));
    }

    private function http(GatewayAccount $account, string $accept = 'application/json'): PendingRequest
    {
        $base = $account->isLive() ? config('m3een.payments.fawry.live_url') : config('m3een.payments.fawry.test_url');

        // accept() set twice would merge into two values, so it is set once here.
        return Http::baseUrl((string) $base)->accept($accept)->asJson()->timeout(20);
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new GatewayException(__('Could not reach :provider. Please try again.', ['provider' => 'Fawry']));
        }

        if ($response->failed()) {
            $detail = $response->json('statusDescription') ?? $response->json('description');
            throw new GatewayException(__(':provider answered with an error: :detail', ['provider' => 'Fawry', 'detail' => is_string($detail) ? mb_substr($detail, 0, 200) : $response->status()]));
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        unset($data['customerMobile'], $data['customerMail'], $data['customerEmail'], $data['customerName'], $data['cardToken'], $data['maskedCardNumber'], $data['messageSignature'], $data['signature']);

        return $data;
    }
}
