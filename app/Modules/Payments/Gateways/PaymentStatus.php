<?php

namespace App\Modules\Payments\Gateways;

/**
 * What the provider says about an order's payment.
 *
 * status: paid, pending, failed.
 */
final readonly class PaymentStatus
{
    public const string PAID = 'paid';

    public const string PENDING = 'pending';

    public const string FAILED = 'failed';

    /** @param  array<string, mixed>  $raw */
    public function __construct(
        public string $status,
        public ?string $transactionRef = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
        public ?int $feeMinor = null,
        public ?string $paymentMethod = null,
        public ?string $failureReason = null,
        public array $raw = [],
        // A failure that ends the checkout (expired, cancelled). A declined
        // card is not final: the student can try again on the same page.
        public bool $final = false,
    ) {}

    /** @param  array<string, mixed>  $raw */
    public static function pending(array $raw = []): self
    {
        return new self(self::PENDING, raw: $raw);
    }
}
