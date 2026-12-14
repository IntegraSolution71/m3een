<?php

namespace App\Modules\Platform\Services;

use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use Closure;

/**
 * Runs Super Admin code for one academy inside that academy's own
 * database scope, so row-level security still applies to staff. An
 * unknown academy id is a 404.
 */
class AcademyScope
{
    public function __construct(private readonly DatabaseScope $scope) {}

    /**
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function run(string $tenantId, Closure $callback, ?string $userId = null): mixed
    {
        $tenant = (new Tenant)->forceFill(['id' => $tenantId]);
        $tenant->exists = true;

        return $this->scope->run($tenant, function () use ($tenant, $callback) {
            $found = Tenant::query()->whereKey($tenant->id)->first();
            abort_if($found === null, 404);
            $tenant->setRawAttributes($found->getAttributes(), true);

            return $callback($tenant);
        }, $userId ?? auth()->user()?->id);
    }
}
