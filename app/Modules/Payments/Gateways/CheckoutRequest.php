<?php

namespace App\Modules\Payments\Gateways;

/** What a gateway needs besides the order to start a hosted checkout. */
final readonly class CheckoutRequest
{
    public function __construct(
        public string $customerName,
        public string $customerEmail,
        public ?string $customerPhone,
        public string $description,
        public string $returnUrl,
        public string $cancelUrl,
        public string $webhookUrl,
        public string $locale,
    ) {}
}
