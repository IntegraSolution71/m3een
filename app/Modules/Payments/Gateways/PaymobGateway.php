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
 * Paymob (Egypt), with the academy's own Paymob account.
 *
 * Checkout: the Intention API creates a payment intention for the order
 * (amount, currency, the academy's integration ids, our order number as
 * special_reference, the webhook and return addresses); the student is
 * sent to Paymob's Unified Checkout with the account's public key and the
 * intention's client secret.
 *
 * Webhook: Paymob's "transaction processed" callback, a JSON body with
 * type TRANSACTION and obj, and an `hmac` query parameter: HMAC-SHA512,
 * keyed with the account's HMAC secret, of 20 fields of obj concatenated
 * in a fixed order.
 * [Source: developers.paymob.com "HMAC Transaction Callback" (field order,
 *  SHA-512, hmac in the query string)]
 * [Source: developers.paymob.com "Unified Checkout redirection": Egypt
 *  https://eg.checkout.paymob.com/?publicKey=...&clientSecret=... ; the base is
 *  configurable (M3EEN_PAYMOB_CHECKOUT_URL)]
 *
 * The exact Intention, transaction inquiry and refund endpoints and field
 * names below are [Memory, unverified]: check them against Paymob's API
 * reference and a sandbox account before launch:
 *   POST {base}/v1/intention/                          Authorization: Token <secret key>
 *   POST {base}/api/auth/tokens {api_key}              -> token
 *   POST {base}/api/ecommerce/orders/transaction_inquiry {merchant_order_id}  Bearer token
 *   POST {base}/api/acceptance/void_refund/refund {transaction_id, amount_cents}  Authorization: Token <secret key>
 */
class PaymobGateway implements PaymentGateway
{
    /** The fields of obj in the order Paymob concatenates them. */
    public const array HMAC_FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id',
        'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
        'is_voided', 'order.id', 'owner', 'pending', 'source_data.pan', 'source_data.sub_type',
        'source_data.type', 'success',
    ];

    public function provider(): string
    {
        return 'paymob';
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'secret_key', 'label' => 'Secret key', 'secret' => true, 'required' => true],
            ['key' => 'public_key', 'label' => 'Public key', 'secret' => false, 'required' => true],
            ['key' => 'api_key', 'label' => 'API key', 'secret' => true, 'required' => true, 'hint' => 'Used to check payment status and verify the account.'],
            ['key' => 'integration_ids', 'label' => 'Integration IDs', 'secret' => false, 'required' => true, 'hint' => 'Comma-separated: card, wallet, kiosk...'],
        ];
    }

    public function usesWebhookSecret(): bool
    {
        // The HMAC secret from the Paymob dashboard.
        return true;
    }

    public function currencies(GatewayAccount $account): array
    {
        return ['EGP'];
    }

    public function verifyAccount(GatewayAccount $account): ?string
    {
        $this->authToken($account);

        return null;
    }

    public function createCheckout(GatewayAccount $account, Order $order, CheckoutRequest $request): CheckoutSession
    {
        $integrationIds = array_values(array_filter(array_map(
            fn (string $id) => ctype_digit(trim($id)) ? (int) trim($id) : null,
            explode(',', $account->credential('integration_ids')),
        )));

        [$first, $last] = $this->splitName($request->customerName);

        $response = $this->send(fn () => $this->http()
            ->withHeaders(['Authorization' => 'Token '.$account->credential('secret_key')])
            ->post('/v1/intention/', [
                'amount' => $order->total_minor,
                'currency' => $order->currency,
                'payment_methods' => $integrationIds,
                'items' => [[
                    'name' => mb_substr($request->description, 0, 50),
                    'amount' => $order->total_minor,
                    'description' => mb_substr($request->description, 0, 255),
                    'quantity' => 1,
                ]],
                'billing_data' => [
                    'first_name' => $first,
                    'last_name' => $last,
                    'email' => $request->customerEmail,
                    'phone_number' => $request->customerPhone ?: 'NA',
                    // Paymob requires these fields; M3een does not collect addresses.
                    'apartment' => 'NA', 'floor' => 'NA', 'street' => 'NA', 'building' => 'NA',
                    'city' => 'NA', 'country' => 'EG', 'state' => 'NA', 'postal_code' => 'NA',
                ],
                'special_reference' => $order->number,
                'notification_url' => $request->webhookUrl,
                'redirection_url' => $request->returnUrl,
            ]));

        $clientSecret = $response->json('client_secret');
        $intentionId = $response->json('id');

        if (! is_string($clientSecret) || $clientSecret === '' || $intentionId === null) {
            throw new GatewayException(__('Paymob did not return a checkout.'));
        }

        $checkout = rtrim((string) config('m3een.payments.paymob.checkout_url'), '/').'/?'.http_build_query([
            'publicKey' => $account->credential('public_key'),
            'clientSecret' => $clientSecret,
        ]);

        $orderRef = $response->json('intention_order_id');

        return new CheckoutSession($checkout, (string) $intentionId, $orderRef === null ? null : (string) $orderRef);
    }

    public function parseWebhook(GatewayAccount $account, string $rawBody, array $headers, array $query): ?GatewayEvent
    {
        $body = json_decode($rawBody, true);
        $obj = is_array($body) ? ($body['obj'] ?? null) : null;
        $hmac = $query['hmac'] ?? null;

        if (! is_array($obj) || ! is_string($hmac) || ! self::validHmac((string) $account->webhook_secret_enc, $obj, $hmac)) {
            throw new InvalidSignature('Invalid Paymob HMAC.');
        }

        if (($body['type'] ?? null) !== 'TRANSACTION') {
            return null;
        }

        $status = $this->statusOf($obj);
        // A refund arrives as its own transaction (is_refund) pointing at
        // the parent charge. [Memory, unverified field name: is_refund]
        $isRefund = (bool) ($obj['is_refund'] ?? false);

        return new GatewayEvent(
            eventId: 'txn:'.$obj['id'].':'.($status->status),
            eventType: $isRefund ? 'refund' : 'transaction',
            kind: $isRefund ? GatewayEvent::REFUND : GatewayEvent::PAYMENT,
            orderNumber: self::stringOrNull($obj['order']['merchant_order_id'] ?? null),
            gatewayRef: null,
            payment: $status,
            refundRef: $isRefund ? (string) $obj['id'] : null,
            payload: self::sanitize($body),
        );
    }

    public function fetchPayment(GatewayAccount $account, Order $order): PaymentStatus
    {
        $token = $this->authToken($account);

        $response = $this->send(fn () => $this->http()
            ->withToken($token)
            ->post('/api/ecommerce/orders/transaction_inquiry', ['merchant_order_id' => $order->number]), allowNotFound: true);

        if ($response->status() === 404 || ! is_array($response->json())) {
            return PaymentStatus::pending();
        }

        return $this->statusOf((array) $response->json());
    }

    public function refund(GatewayAccount $account, PaymentTransaction $charge, Refund $refund): RefundResult
    {
        $response = $this->send(fn () => $this->http()
            ->withHeaders(['Authorization' => 'Token '.$account->credential('secret_key')])
            ->post('/api/acceptance/void_refund/refund', [
                'transaction_id' => $charge->gateway_ref,
                'amount_cents' => $refund->amount_minor,
            ]));

        $ok = $response->json('success') === true;
        $pending = $response->json('pending') === true;

        return new RefundResult(
            status: $ok ? 'succeeded' : ($pending ? 'pending' : 'failed'),
            gatewayRef: self::stringOrNull($response->json('id')),
            failureReason: $ok || $pending ? null : (string) ($response->json('data.message') ?? __('Paymob refused the refund.')),
            raw: self::sanitize((array) $response->json()),
        );
    }

    /**
     * Paymob's documented HMAC for the transaction processed callback.
     *
     * @param  array<string, mixed>  $obj
     */
    public static function hmacFor(string $secret, array $obj): string
    {
        $concatenated = '';
        foreach (self::HMAC_FIELDS as $field) {
            $value = data_get($obj, $field);
            $concatenated .= match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => '',
                default => (string) $value,
            };
        }

        return hash_hmac('sha512', $concatenated, $secret);
    }

    /** @param  array<string, mixed>  $obj */
    public static function validHmac(string $secret, array $obj, string $hmac): bool
    {
        return $secret !== '' && hash_equals(self::hmacFor($secret, $obj), strtolower($hmac));
    }

    /** @param  array<string, mixed>  $obj */
    private function statusOf(array $obj): PaymentStatus
    {
        $success = ($obj['success'] ?? false) === true;
        $pending = ($obj['pending'] ?? false) === true;
        $voided = ($obj['is_voided'] ?? false) === true;

        $status = match (true) {
            $pending => PaymentStatus::PENDING,
            $success && ! $voided => PaymentStatus::PAID,
            default => PaymentStatus::FAILED,
        };

        return new PaymentStatus(
            status: $status,
            transactionRef: self::stringOrNull($obj['id'] ?? null),
            amountMinor: isset($obj['amount_cents']) ? (int) $obj['amount_cents'] : null,
            currency: self::stringOrNull($obj['currency'] ?? null),
            feeMinor: null,
            paymentMethod: self::stringOrNull($obj['source_data']['type'] ?? null),
            failureReason: $status === PaymentStatus::FAILED ? self::stringOrNull($obj['data']['message'] ?? null) : null,
            raw: self::sanitize($obj),
        );
    }

    private function authToken(GatewayAccount $account): string
    {
        $response = $this->send(fn () => $this->http()->post('/api/auth/tokens', ['api_key' => $account->credential('api_key')]));
        $token = $response->json('token');

        if (! is_string($token) || $token === '') {
            throw new GatewayException(__('Paymob did not accept the API key.'));
        }

        return $token;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl((string) config('m3een.payments.paymob.api_url'))->acceptJson()->asJson()->timeout(20);
    }

    /** @param  callable(): Response  $call */
    private function send(callable $call, bool $allowNotFound = false): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new GatewayException(__('Could not reach :provider. Please try again.', ['provider' => 'Paymob']));
        }

        if ($response->status() === 401 || $response->status() === 403) {
            throw new GatewayException(__(':provider refused the credentials.', ['provider' => 'Paymob']));
        }

        if ($response->failed() && ! ($allowNotFound && $response->status() === 404)) {
            $detail = $response->json('detail') ?? $response->json('message');
            throw new GatewayException(__(':provider answered with an error: :detail', ['provider' => 'Paymob', 'detail' => is_string($detail) ? mb_substr($detail, 0, 200) : $response->status()]));
        }

        return $response;
    }

    /** @return array{0: string, 1: string} */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = $parts[0] ?? 'Student';
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $first;

        return [$first, $last];
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    /**
     * Drops anything card-related or personal before a payload is stored.
     *
     * Payloads mix objects and lists, so keys may be strings or integers.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function sanitize(array $data): array
    {
        $drop = ['pan', 'card_num', 'masked_pan', 'card_holder_name', 'billing_data', 'shipping_data', 'customer', 'token', 'client_secret', 'payment_key_claims', 'phone_number', 'email'];

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $drop, true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = self::sanitize($value);
            }
        }

        return $data;
    }
}
