<?php

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\TenantContext;

/**
 * For queued jobs that work on one academy's data.
 *
 * The academy in scope when the job is dispatched is stored in the job's
 * payload, and the ScopeToTenant middleware restores it (and the database
 * setting) before handle() runs. Dispatching with no academy in scope
 * fails at once, so a tenant job can never run unscoped.
 */
trait TenantJob
{
    public ?string $tenantId = null;

    public function captureTenant(): void
    {
        $this->tenantId = app(TenantContext::class)->id()
            ?? throw new MissingTenantContext('A tenant job was dispatched with no academy in scope.');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new ScopeToTenant];
    }
}
