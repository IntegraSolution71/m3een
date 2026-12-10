<?php

namespace App\Modules\Tenancy\Concerns;

use App\Modules\Tenancy\Exceptions\CrossTenantWrite;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Application-level tenant guard for tenant-owned models.
 *
 * Reads get "where tenant_id = <current>" automatically and throw when no
 * academy is in scope; writes get tenant_id filled in and refuse a different
 * one. Row-level security in PostgreSQL enforces the same rule again below.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $tenantId = app(TenantContext::class)->id()
                ?? throw MissingTenantContext::forModel(static::class);

            $builder->where($builder->qualifyColumn('tenant_id'), $tenantId);
        });

        static::creating(function (Model $model) {
            $tenantId = app(TenantContext::class)->id()
                ?? throw MissingTenantContext::forModel(static::class);

            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', $tenantId);
            } elseif ($model->getAttribute('tenant_id') !== $tenantId) {
                throw CrossTenantWrite::forModel(static::class);
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('tenant_id')) {
                throw CrossTenantWrite::forModel(static::class);
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Queries without the tenant filter. Row-level security still applies,
     * so this only widens what a policy such as membership_self allows.
     *
     * @return Builder<static>
     */
    public static function withoutTenantScope(): Builder
    {
        return static::query()->withoutGlobalScope('tenant');
    }
}
