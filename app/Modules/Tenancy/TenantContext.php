<?php

namespace App\Modules\Tenancy;

use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Models\Tenant;

/**
 * The academy the current request or job works for.
 *
 * It is set only from the host name (web and API) or from a job's own
 * payload, never from anything the browser sends. Use DatabaseScope to
 * change it, so the database setting always moves with it.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private ?Membership $membership = null;

    private bool $membershipLoaded = false;

    public function set(?Tenant $tenant): void
    {
        if ($tenant?->id !== $this->tenant?->id) {
            $this->membership = null;
            $this->membershipLoaded = false;
        }

        $this->tenant = $tenant;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?string
    {
        return $this->tenant?->id;
    }

    public function check(): bool
    {
        return $this->tenant !== null;
    }

    public function require(): Tenant
    {
        return $this->tenant ?? throw new MissingTenantContext('No tenant in scope.');
    }

    /** The signed-in person's membership in the academy in scope, if any. */
    public function membershipFor(?string $userId): ?Membership
    {
        if ($this->tenant === null || $userId === null) {
            return null;
        }

        if (! $this->membershipLoaded || $this->membership?->user_id !== $userId) {
            $this->membership = Membership::query()->where('user_id', $userId)->first();
            $this->membershipLoaded = true;
        }

        return $this->membership;
    }

    public function forgetMembership(): void
    {
        $this->membership = null;
        $this->membershipLoaded = false;
    }
}
