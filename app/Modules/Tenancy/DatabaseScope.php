<?php

namespace App\Modules\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Binds the PostgreSQL session settings that row-level security reads
 * (app.tenant_id, app.user_id) to the current transaction.
 *
 * set_config(..., true) is the function form of SET LOCAL: the value ends
 * with the transaction, so a pooled or reused connection never carries one
 * academy's scope into the next request. Every call is wrapped in a
 * transaction, and the previous values are restored afterwards so nested
 * scopes (a platform job looping over tenants) are safe.
 */
final class DatabaseScope
{
    private ?string $userId = null;

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(?Tenant $tenant, Closure $callback, ?string $userId = null): mixed
    {
        return DB::transaction(function () use ($tenant, $callback, $userId) {
            $previousTenant = $this->context->tenant();
            $previousUser = $this->userId;

            $this->context->set($tenant);
            $this->userId = $userId;
            $this->apply();

            try {
                $result = $callback();
            } catch (\Throwable $e) {
                // The transaction (or savepoint) is rolled back by the caller,
                // which also undoes the settings made inside it.
                $this->context->set($previousTenant);
                $this->userId = $previousUser;

                throw $e;
            }

            $this->context->set($previousTenant);
            $this->userId = $previousUser;
            $this->apply();

            return $result;
        });
    }

    /** Sets the signed-in user for the rest of the current transaction. */
    public function bindUser(?string $userId): void
    {
        $this->userId = $userId;
        $this->apply();
    }

    public function userId(): ?string
    {
        return $this->userId;
    }

    private function apply(): void
    {
        if (DB::transactionLevel() === 0) {
            // Outside a transaction SET LOCAL would silently do nothing.
            return;
        }

        DB::select(
            "SELECT set_config('app.tenant_id', ?, true), set_config('app.user_id', ?, true)",
            [$this->context->id() ?? '', $this->userId ?? ''],
        );
    }
}
