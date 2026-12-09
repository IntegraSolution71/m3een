<?php

namespace App\Modules\Billing\Services;

use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Payments\Gateways\CheckoutRequest;
use App\Modules\Payments\Gateways\CheckoutSession;
use App\Modules\Payments\Gateways\GatewayEvent;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\PaymentGateway;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;

/**
 * Bedaya's own merchant account, used to collect M3een fees.
 *
 * It reuses the phase 5 gateway adapters (one code path per provider) but
 * never touches an academy's gateway account or orders: the account is
 * built in memory from config (m3een.billing.gateway) and the "order" the
 * adapter sees is an unsaved stand-in carrying the invoice's number and
 * amount. Neither is ever written to the academy tables.
 */
class BillingGateway
{
    /** A fixed id for the in-memory account (adapters use it as a cache key). */
    public const string ACCOUNT_ID = '00000000-0000-4000-8000-00000000b111';

    public function __construct(private readonly GatewayRegistry $registry) {}

    public function isConfigured(): bool
    {
        return $this->registry->has($this->provider()) && config('m3een.billing.gateway.credentials') !== [];
    }

    public function provider(): string
    {
        return (string) config('m3een.billing.gateway.provider');
    }

    public function adapter(): PaymentGateway
    {
        return $this->registry->get($this->provider());
    }

    public function account(): GatewayAccount
    {
        $account = new GatewayAccount;
        $account->forceFill([
            'id' => self::ACCOUNT_ID,
            'provider' => $this->provider(),
            'mode' => config('m3een.billing.gateway.mode') === 'live' ? 'live' : 'test',
            'status' => 'active',
            'is_enabled' => true,
            'credentials_enc' => (array) config('m3een.billing.gateway.credentials'),
            'webhook_secret_enc' => config('m3een.billing.gateway.webhook_secret'),
        ]);

        return $account;
    }

    /** The unsaved stand-in the adapter reads: number, amount, currency, refs. */
    public function orderFor(SaasInvoice $invoice): Order
    {
        $order = new Order;
        $order->forceFill([
            'id' => $invoice->id,
            'number' => $invoice->number,
            'total_minor' => $invoice->total_minor,
            'subtotal_minor' => $invoice->total_minor,
            'currency' => $invoice->currency,
            'expires_at' => $invoice->due_at->isFuture() ? $invoice->due_at : now()->addDay(),
            'gateway_ref' => $invoice->gateway_ref,
            'gateway_order_ref' => $invoice->gateway_order_ref,
            'provider' => $invoice->provider,
            // Fawry asks for a customer profile id: the academy's id.
            'student_membership_id' => $invoice->tenant_id,
        ]);

        return $order;
    }

    public function checkout(SaasInvoice $invoice, CheckoutRequest $request): CheckoutSession
    {
        return $this->adapter()->createCheckout($this->account(), $this->orderFor($invoice), $request);
    }

    public function fetch(SaasInvoice $invoice): PaymentStatus
    {
        return $this->adapter()->fetchPayment($this->account(), $this->orderFor($invoice));
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $query
     */
    public function parseWebhook(string $raw, array $headers, array $query): ?GatewayEvent
    {
        return $this->adapter()->parseWebhook($this->account(), $raw, $headers, $query);
    }

    public function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/webhooks/billing/'.$this->provider();
    }
}
