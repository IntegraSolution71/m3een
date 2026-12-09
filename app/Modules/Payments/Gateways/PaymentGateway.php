<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;

/**
 * One payment provider, used with an academy's own merchant account.
 *
 * Every method talks to the provider with that account's credentials and
 * nothing else. The money never passes through M3een. No method receives
 * or returns card data: checkout happens on the provider's hosted page.
 */
interface PaymentGateway
{
    /** paymob, fawry, stripe, paypal */
    public function provider(): string;

    /**
     * The credentials an academy enters, in order.
     *
     * @return list<array{key: string, label: string, secret: bool, required: bool, hint?: string}>
     */
    public function credentialFields(): array;

    /** Whether the provider signs webhooks with a separate secret the academy pastes in. */
    public function usesWebhookSecret(): bool;

    /** @return list<string> ISO currencies this adapter can charge */
    public function currencies(GatewayAccount $account): array;

    /**
     * Calls the provider with the account's credentials to prove they work.
     *
     * @return string|null a short description of the account (email, merchant name), if the provider gives one
     *
     * @throws GatewayException when the credentials do not work
     */
    public function verifyAccount(GatewayAccount $account): ?string;

    /**
     * Starts a hosted checkout for the order.
     *
     * @throws GatewayException
     */
    public function createCheckout(GatewayAccount $account, Order $order, CheckoutRequest $request): CheckoutSession;

    /**
     * Checks a webhook's signature and reads it. Returns null for events
     * that do not concern a payment or refund.
     *
     * @param  array<string, string>  $headers  lower-case header names
     * @param  array<string, mixed>  $query
     *
     * @throws InvalidSignature
     */
    public function parseWebhook(GatewayAccount $account, string $rawBody, array $headers, array $query): ?GatewayEvent;

    /**
     * Asks the provider, server to server, what happened to the order's
     * payment. Used by the return page, retries and reconciliation.
     *
     * @throws GatewayException
     */
    public function fetchPayment(GatewayAccount $account, Order $order): PaymentStatus;

    /**
     * Refunds part or all of a charge.
     *
     * @throws GatewayException
     */
    public function refund(GatewayAccount $account, PaymentTransaction $charge, Refund $refund): RefundResult;
}
