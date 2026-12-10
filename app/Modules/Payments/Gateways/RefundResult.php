<?php

namespace App\Modules\Payments\Gateways;

/** status: succeeded, pending (confirmed later by webhook), failed. */
final readonly class RefundResult
{
    /** @param  array<string, mixed>  $raw */
    public function __construct(
        public string $status,
        public ?string $gatewayRef = null,
        public ?string $failureReason = null,
        public array $raw = [],
    ) {}
}
