<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Models\PaymentTransaction;
use App\Modules\Payments\Models\Refund;

/**
 * Manual transfers: the student sends money to the academy by InstaPay, a
 * mobile wallet (Vodafone Cash and the like) or a bank transfer, then
 * uploads a photo of the receipt on the order page. Academy staff check
 * their own account and approve or reject it (ManualTransfers).
 *
 * There is no provider to call. The "credentials" are the academy's
 * public transfer details, shown to the student, so none of them is
 * secret. A payment counts only once staff approved a receipt: nothing
 * the student sends confirms anything by itself.
 */
class ManualTransferGateway implements PaymentGateway
{
    public const string PROVIDER = 'manual';

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function credentialFields(): array
    {
        return [
            ['key' => 'instapay', 'label' => 'InstaPay address or link', 'secret' => false, 'required' => false, 'hint' => 'For example name@instapay or the InstaPay payment link.'],
            ['key' => 'wallet_number', 'label' => 'Mobile wallet number (Vodafone Cash, etc.)', 'secret' => false, 'required' => false],
            ['key' => 'bank_details', 'label' => 'Bank account details', 'secret' => false, 'required' => false, 'hint' => 'Bank name, account holder and account number or IBAN.'],
            ['key' => 'instructions', 'label' => 'Instructions for students', 'secret' => false, 'required' => false, 'hint' => 'Shown on the payment page, for example "Write your order number in the transfer note".'],
            ['key' => 'review_minutes', 'label' => 'Usual review time (minutes)', 'secret' => false, 'required' => false, 'hint' => 'Shown to students while they wait. Default 30.'],
            ['key' => 'currency', 'label' => 'Currency', 'secret' => false, 'required' => false, 'hint' => 'Three letters, default EGP.'],
        ];
    }

    public function usesWebhookSecret(): bool
    {
        return false;
    }

    public function currencies(GatewayAccount $account): array
    {
        $currency = strtoupper(trim($account->credential('currency')));

        return [preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'EGP'];
    }

    public function verifyAccount(GatewayAccount $account): ?string
    {
        $methods = array_filter([
            trim($account->credential('instapay')),
            trim($account->credential('wallet_number')),
            trim($account->credential('bank_details')),
        ], fn (string $v) => $v !== '');

        if ($methods === []) {
            throw new GatewayException(__('Add at least one way to pay: an InstaPay address, a wallet number or bank details.'));
        }

        $currency = trim($account->credential('currency'));
        if ($currency !== '' && ! preg_match('/^[A-Za-z]{3}$/', $currency)) {
            throw new GatewayException(__('The currency must be a three-letter code such as EGP.'));
        }

        $minutes = trim($account->credential('review_minutes'));
        if ($minutes !== '' && (! ctype_digit($minutes) || (int) $minutes < 1 || (int) $minutes > 10080)) {
            throw new GatewayException(__('The review time must be a number of minutes between 1 and 10080.'));
        }

        return null;
    }

    /** The student stays on M3een: the order page shows the details and the upload form. */
    public function createCheckout(GatewayAccount $account, Order $order, CheckoutRequest $request): CheckoutSession
    {
        return new CheckoutSession(
            redirectUrl: $request->cancelUrl,
            gatewayRef: 'manual:'.$order->number,
        );
    }

    /** Nobody may report a manual payment from outside. */
    public function parseWebhook(GatewayAccount $account, string $rawBody, array $headers, array $query): ?GatewayEvent
    {
        throw new InvalidSignature('Manual transfers have no webhooks.');
    }

    /** Paid once staff approved a receipt; otherwise still waiting. */
    public function fetchPayment(GatewayAccount $account, Order $order): PaymentStatus
    {
        $receipt = PaymentReceipt::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentReceipt::APPROVED)
            ->first();

        if ($receipt === null) {
            return PaymentStatus::pending();
        }

        return new PaymentStatus(
            status: PaymentStatus::PAID,
            transactionRef: $receipt->transactionRef(),
            amountMinor: $order->total_minor,
            currency: $order->currency,
            paymentMethod: $receipt->method,
            raw: ['receipt_id' => $receipt->id, 'reviewed_by' => $receipt->reviewed_by],
        );
    }

    /**
     * M3een cannot send the money back: staff return it themselves (same
     * way it came) and the refund records that they did.
     */
    public function refund(GatewayAccount $account, PaymentTransaction $charge, Refund $refund): RefundResult
    {
        return new RefundResult(
            status: 'succeeded',
            gatewayRef: 'manual-refund:'.$refund->id,
            raw: ['note' => 'Returned by the academy outside M3een.'],
        );
    }

    public static function reviewMinutes(GatewayAccount $account): int
    {
        $minutes = trim($account->credential('review_minutes'));

        return ctype_digit($minutes) && (int) $minutes > 0 ? (int) $minutes : 30;
    }

    /**
     * What the student needs to make the transfer.
     *
     * @return array{instapay: ?string, wallet_number: ?string, bank_details: ?string, instructions: ?string, review_minutes: int}
     */
    public static function details(GatewayAccount $account): array
    {
        $value = fn (string $key) => ($v = trim($account->credential($key))) === '' ? null : $v;

        return [
            'instapay' => $value('instapay'),
            'wallet_number' => $value('wallet_number'),
            'bank_details' => $value('bank_details'),
            'instructions' => $value('instructions'),
            'review_minutes' => self::reviewMinutes($account),
        ];
    }
}
