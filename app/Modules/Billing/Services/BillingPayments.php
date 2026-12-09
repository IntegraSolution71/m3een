<?php

namespace App\Modules\Billing\Services;

use App\Models\User;
use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Models\PlatformLedgerEntry;
use App\Modules\Billing\Models\SaasInvoice;
use App\Modules\Billing\Models\SaasPayment;
use App\Modules\Payments\Gateways\CheckoutRequest;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Gateways\PaymentStatus;
use App\Modules\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Money from an academy to Bedaya: hosted checkout on Bedaya's gateway,
 * server-side confirmation, manual (bank transfer) payments recorded by
 * Bedaya staff, and Bedaya's revenue ledger.
 *
 * An invoice is paid only when the gateway confirms it to the server (a
 * signed webhook or a server-side query) or a staff member records the
 * transfer. The browser's return is never trusted.
 */
class BillingPayments
{
    public function __construct(
        private readonly BillingGateway $gateway,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly TenantContext $context,
    ) {}

    /**
     * Starts a hosted checkout for the invoice and returns the address of
     * the gateway's page, or null when nothing is left to pay.
     *
     * @throws BillingError
     */
    public function checkout(SaasInvoice $invoice, User $payer, string $locale): ?string
    {
        if (! $invoice->isOpen()) {
            throw new BillingError(__('billing.invoice_not_open'));
        }

        if ($invoice->total_minor === 0) {
            $this->settleWithoutPayment($invoice);

            return null;
        }

        if (! $this->gateway->isConfigured()) {
            throw new BillingError(__('billing.gateway_unavailable'));
        }

        $tenant = $this->context->require();
        $invoiceUrl = $tenant->url('/manage/billing/invoices/'.$invoice->id);

        try {
            $session = $this->gateway->checkout($invoice, new CheckoutRequest(
                customerName: $payer->name,
                customerEmail: $payer->email,
                customerPhone: null,
                description: __('billing.checkout_description', ['number' => $invoice->number, 'academy' => $tenant->name]),
                returnUrl: $invoiceUrl.'/return',
                cancelUrl: $invoiceUrl,
                webhookUrl: $this->gateway->webhookUrl(),
                locale: $locale,
            ));
        } catch (GatewayException $e) {
            report($e);

            throw new BillingError(__('billing.gateway_refused'));
        }

        $invoice->update([
            'provider' => $this->gateway->provider(),
            'gateway_ref' => $session->gatewayRef,
            'gateway_order_ref' => $session->gatewayOrderRef,
            'checkout_url' => $session->redirectUrl,
        ]);

        return $session->redirectUrl;
    }

    /**
     * Asks Bedaya's gateway, server to server, about an open invoice.
     * Returns true when this call found it paid.
     */
    public function refresh(SaasInvoice $invoice): bool
    {
        if (! $invoice->isOpen() || $invoice->gateway_ref === null || ! $this->gateway->isConfigured() || $invoice->provider !== $this->gateway->provider()) {
            return false;
        }

        try {
            $status = $this->gateway->fetch($invoice);
        } catch (GatewayException $e) {
            report($e);

            return false;
        }

        $invoice->update(['last_checked_at' => now()]);

        if ($status->status !== PaymentStatus::PAID) {
            return false;
        }

        $this->recordGatewayPayment($invoice, $status, 'query');

        return true;
    }

    /** A payment confirmed by Bedaya's gateway (webhook or query). */
    public function recordGatewayPayment(SaasInvoice $invoice, PaymentStatus $status, string $confirmedBy): SaasPayment
    {
        return $this->record($invoice, [
            'method' => 'gateway',
            'provider' => $invoice->provider ?? $this->gateway->provider(),
            'reference' => (string) ($status->transactionRef ?? $invoice->gateway_ref),
            'amount_minor' => (int) ($status->amountMinor ?? 0),
            'currency' => (string) ($status->currency ?? $invoice->currency),
            'confirmed_by' => $confirmedBy,
            'raw' => $status->raw,
            'occurred_at' => now(),
        ], 'gateway');
    }

    /**
     * A bank transfer or cash payment, recorded by Bedaya staff.
     *
     * @throws BillingError
     */
    public function recordManual(SaasInvoice $invoice, string $method, string $reference, int $amountMinor, CarbonImmutable $receivedAt, string $staffUserId): SaasPayment
    {
        if ($amountMinor <= 0) {
            throw new BillingError(__('billing.amount_invalid'));
        }

        return $this->record($invoice, [
            'method' => $method,
            'provider' => null,
            'reference' => $reference,
            'amount_minor' => $amountMinor,
            'currency' => $invoice->currency,
            'confirmed_by' => 'manual',
            'recorded_by' => $staffUserId,
            'occurred_at' => $receivedAt,
        ], $method);
    }

    /** An invoice whose credit covers everything: paid with no money moving. */
    public function settleWithoutPayment(SaasInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice = SaasInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $invoice->isOpen() || $invoice->total_minor !== 0) {
                return;
            }

            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'paid_via' => 'credit']);
            $this->lifecycle->invoicePaid($invoice);
        });
    }

    /**
     * Money Bedaya gave back (through its gateway's dashboard or by
     * transfer): a negative ledger row. Access is not changed here.
     */
    public function recordRefund(SaasInvoice $invoice, int $amountMinor, string $memo, string $staffUserId): PlatformLedgerEntry
    {
        $paid = (int) PlatformLedgerEntry::query()->where('invoice_id', $invoice->id)->sum('amount_minor');
        if ($amountMinor <= 0 || $amountMinor > $paid) {
            throw new BillingError(__('billing.refund_too_large'));
        }

        return PlatformLedgerEntry::query()->create([
            'entry_type' => 'refund',
            'revenue_type' => $invoice->revenueType(),
            'invoice_id' => $invoice->id,
            'amount_minor' => -$amountMinor,
            'currency' => $invoice->currency,
            'memo' => mb_substr($memo, 0, 300),
            'created_by' => $staffUserId,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Stores the payment once (by method, provider and reference), writes
     * the ledger row, and marks the invoice paid when the money matches.
     * Anything unexpected is flagged on the invoice for Bedaya staff, never
     * silently accepted or dropped.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function record(SaasInvoice $invoice, array $attributes, string $paidVia): SaasPayment
    {
        return DB::transaction(function () use ($invoice, $attributes, $paidVia) {
            /** @var SaasInvoice $invoice */
            $invoice = SaasInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            $existing = SaasPayment::query()
                ->where('method', $attributes['method'])
                ->where('provider', $attributes['provider'])
                ->where('reference', $attributes['reference'])
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($attributes['amount_minor'] <= 0) {
                // The gateway said paid without an amount: take the invoice's.
                $attributes['amount_minor'] = $invoice->total_minor;
            }

            $payment = SaasPayment::query()->create(['invoice_id' => $invoice->id, ...$attributes]);

            PlatformLedgerEntry::query()->create([
                'entry_type' => 'charge',
                'revenue_type' => $invoice->revenueType(),
                'invoice_id' => $invoice->id,
                'payment_id' => $payment->id,
                'amount_minor' => $payment->amount_minor,
                'currency' => $payment->currency,
                'created_by' => $attributes['recorded_by'] ?? null,
                'occurred_at' => $payment->occurred_at,
            ]);

            $review = match (true) {
                $invoice->status === 'paid' => 'paid_twice',
                $invoice->status === 'void' => 'paid_after_void',
                $payment->currency !== $invoice->currency => 'currency_mismatch',
                default => null,
            };

            if ($review === null) {
                $received = (int) SaasPayment::query()->where('invoice_id', $invoice->id)->where('currency', $invoice->currency)->sum('amount_minor');
                if ($received < $invoice->total_minor) {
                    $review = 'amount_mismatch';
                } else {
                    $invoice->fill([
                        'status' => 'paid',
                        'paid_at' => now(),
                        'paid_via' => $paidVia,
                        'review_reason' => $received > $invoice->total_minor ? 'amount_mismatch' : null,
                    ])->save();

                    $this->lifecycle->invoicePaid($invoice);
                    $this->lifecycle->notifyOwners('billing_payment', [
                        'number' => $invoice->number,
                        'amount' => SubscriptionLifecycle::money($payment->amount_minor, $payment->currency),
                    ], $invoice);

                    return $payment;
                }
            }

            $invoice->update(['review_reason' => $review]);

            return $payment;
        });
    }
}
