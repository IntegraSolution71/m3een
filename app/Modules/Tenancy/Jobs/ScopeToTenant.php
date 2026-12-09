<?php

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Tenant;
use Closure;

/**
 * Job middleware: runs the job inside its academy's scope (one transaction
 * with app.tenant_id set). A job without a tenant id fails.
 */
class ScopeToTenant
{
    public function handle(object $job, Closure $next): mixed
    {
        $tenantId = $job->tenantId ?? null;

        if (! is_string($tenantId) || $tenantId === '') {
            throw new MissingTenantContext('Tenant job '.$job::class.' has no tenant id.');
        }

        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $tenant->exists = true;

        return app(DatabaseScope::class)->run($tenant, function () use ($tenant, $job, $next) {
            $tenant->refresh();

            return $next($job);
        });
    }
}
