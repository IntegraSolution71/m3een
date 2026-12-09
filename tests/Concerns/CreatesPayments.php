<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Payments\Gateways\PaymobGateway;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Gateway accounts, a faked Paymob API and signed Paymob callbacks.
 * Needs CreatesTenants. No real gateway is ever called.
 */
trait CreatesPayments
{
    protected const string PAYMOB_HMAC = 'paymob-hmac-secret';

    /** What the faked Paymob transaction inquiry answers; null = not found. */
    protected ?array $paymobInquiry = null;

    /** When set, the faked intention call is refused with this message. */
    protected ?string $paymobIntentionError = null;

    /** What the faked Paymob refund call answers. */
    protected array $paymobRefund = ['id' => 880001, 'success' => true, 'pending' => false];

    protected function fakePaymob(): void
    {
        Http::fake([
            'accept.paymob.com/v1/intention/' => fn () => $this->paymobIntentionError !== null
                ? Http::response(['detail' => $this->paymobIntentionError], 400)
                : Http::response(['id' => 'pi_test_'.uniqid(), 'client_secret' => 'egy_csk_test_123', 'intention_order_id' => 4242], 201),
            'accept.paymob.com/api/auth/tokens' => Http::response(['token' => 'auth-token'], 201),
            'accept.paymob.com/api/ecommerce/orders/transaction_inquiry' => fn () => $this->paymobInquiry === null
                ? Http::response(['detail' => 'Not found'], 404)
                : Http::response($this->paymobInquiry, 200),
            'accept.paymob.com/api/acceptance/void_refund/refund' => fn () => Http::response($this->paymobRefund, 200),
        ]);
    }

    /** @param  array<string, mixed>  $overrides */
    protected function gatewayAccount(Tenant $tenant, string $provider = 'paymob', array $overrides = []): GatewayAccount
    {
        return $this->inTenant($tenant, fn () => GatewayAccount::query()->create([
            'provider' => $provider,
            'mode' => 'test',
            'status' => 'active',
            'verified_at' => now(),
            'credentials_enc' => match ($provider) {
                'paymob' => ['secret_key' => 'sk_test', 'public_key' => 'pk_test', 'api_key' => 'api_test', 'integration_ids' => '111,222'],
                'fawry' => ['merchant_code' => 'MERCHANT1', 'secure_key' => 'fawry-secure'],
                'stripe' => ['secret_key' => 'sk_test_stripe'],
                'paypal' => ['client_id' => 'pp-client', 'client_secret' => 'pp-secret', 'webhook_id' => 'WH-1'],
            },
            'webhook_secret_enc' => match ($provider) {
                'paymob' => self::PAYMOB_HMAC,
                'stripe' => 'whsec_test',
                default => null,
            },
            ...$overrides,
        ]));
    }

    /** Starts a checkout as the student, the way the "Buy" button does. */
    protected function buy(Tenant $tenant, User $student, string $slug, string $kind = 'courses', ?string $provider = null): TestResponse
    {
        return $this->actingAs($student)->post($this->host($tenant, "/{$kind}/{$slug}/buy"), array_filter(['provider' => $provider]), ['X-Inertia' => 'true']);
    }

    protected function latestOrder(Tenant $tenant): Order
    {
        return $this->inTenant($tenant, fn () => Order::query()->latest()->orderByDesc('id')->firstOrFail());
    }

    /**
     * A Paymob "transaction processed" object for the order.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function paymobTransaction(Order $order, array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => 70000001,
            'amount_cents' => $order->total_minor,
            'created_at' => '2026-12-09T20:00:00.000000',
            'currency' => $order->currency,
            'error_occured' => false,
            'has_parent_transaction' => false,
            'integration_id' => 111,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => 4242, 'merchant_order_id' => $order->number],
            'owner' => 9001,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ], $overrides);
    }

    /** @param  array<string, mixed>  $obj */
    protected function paymobCallback(GatewayAccount $account, array $obj, ?string $secret = null): TestResponse
    {
        $body = (string) json_encode(['type' => 'TRANSACTION', 'obj' => $obj]);
        $hmac = PaymobGateway::hmacFor($secret ?? self::PAYMOB_HMAC, $obj);

        return $this->call('POST', $this->central("/webhooks/payments/paymob/{$account->id}?hmac={$hmac}"), [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
    }
}
