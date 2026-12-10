<?php

namespace App\Modules\Tenancy\Domains;

final readonly class SslStatus
{
    /**
     * @param  'pending'|'active'|'failed'  $status
     */
    public function __construct(
        public string $status,
        public ?string $providerRef = null,
        public ?string $error = null,
    ) {}

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
