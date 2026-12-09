<?php

namespace App\Modules\Payments\Gateways;

/**
 * A verified webhook, read into what M3een needs.
 *
 * kind: payment (a charge succeeded, failed or is pending) or refund.
 * The order is found by its number (our merchant reference) or by the
 * provider's checkout id.
 */
final readonly class GatewayEvent
{
    public const string PAYMENT = 'payment';

    public const string REFUND = 'refund';

    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public string $eventId,
        public string $eventType,
        public string $kind,
        public ?string $orderNumber,
        public ?string $gatewayRef,
        public PaymentStatus $payment,
        public ?string $refundRef = null,
        public array $payload = [],
    ) {}
}
