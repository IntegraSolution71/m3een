<?php

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Domains\CustomDomainService;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-checks one custom domain's DNS and certificate, inside its academy's
 * scope (TenantJob). Dispatched by m3een:domains-check.
 */
class CheckCustomDomain implements ShouldQueue
{
    use Queueable, TenantJob;

    public int $tries = 1;

    public function __construct(public string $domainId)
    {
        $this->captureTenant();
    }

    public function handle(CustomDomainService $domains): void
    {
        $domain = TenantDomain::query()->find($this->domainId);

        if ($domain !== null) {
            $domains->check($domain);
        }
    }
}
