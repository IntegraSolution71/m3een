<?php

namespace App\Modules\Payments\Gateways;

/** Where to send the student, and the provider's id for this checkout. */
final readonly class CheckoutSession
{
    public function __construct(
        public string $redirectUrl,
        public string $gatewayRef,
        public ?string $gatewayOrderRef = null,
    ) {}
}
