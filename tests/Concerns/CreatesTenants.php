<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Services\TenantProvisioner;
use Closure;
use Illuminate\Support\Collection;

/**
 * Helpers to build academies the way the application does: through the
 * provisioner and inside each academy's database scope.
 */
trait CreatesTenants
{
    protected function academy(string $slug, string $type = Tenant::TYPE_INSTITUTION, ?User $owner = null): Tenant
    {
        $owner ??= User::factory()->withTwoFactor()->create();

        return app(TenantProvisioner::class)->provision($owner, [
            'name' => ucfirst($slug).' Academy',
            'slug' => $slug,
            'type' => $type,
        ]);
    }

    /**
     * Puts the academy on a paid plan for a month, as if the owner had
     * paid (phase 6). New academies start on the free trial.
     */
    protected function onPlan(Tenant $tenant, string $code, string $interval = 'month'): Tenant
    {
        $this->inTenant($tenant, function () use ($tenant, $code, $interval) {
            $plan = Plan::query()->where('code', $code)->firstOrFail();
            Subscription::query()->firstOrFail()->update([
                'plan_id' => $plan->id,
                'status' => Subscription::ACTIVE,
                'interval' => $interval,
                'period_amount_minor' => (int) $plan->priceFor($interval, 'EGP'),
                'current_period_start' => now(),
                'current_period_end' => $interval === 'year' ? now()->addYear() : now()->addMonth(),
                'activated_at' => now(),
            ]);
            $tenant->refresh()->update(['status' => 'active']);
            app(Entitlements::class)->forget();
        });

        return $tenant;
    }

    protected function ownerOf(Tenant $tenant): User
    {
        return $this->inTenant($tenant, fn () => Membership::query()
            ->whereHas('roleAssignments.role', fn ($q) => $q->where('key', 'owner'))
            ->firstOrFail()
            ->user);
    }

    /**
     * Adds a person to the academy with one role.
     */
    protected function member(Tenant $tenant, string $role, ?User $user = null, ?string $branchId = null): User
    {
        $user ??= User::factory()->create();

        $this->inTenant($tenant, function () use ($user, $role, $branchId) {
            $membership = Membership::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['status' => Membership::STATUS_ACTIVE, 'joined_at' => now()],
            );
            app(MembershipService::class)->assign($membership, $role, $branchId);
        });

        return $user;
    }

    protected function branch(Tenant $tenant, array $attributes = []): Branch
    {
        return $this->inTenant($tenant, fn () => Branch::factory()->create($attributes));
    }

    protected function membershipOf(Tenant $tenant, User $user): Membership
    {
        return $this->inTenant($tenant, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inTenant(Tenant $tenant, Closure $callback): mixed
    {
        return app(DatabaseScope::class)->run($tenant, $callback);
    }

    /** Roles of a person in an academy. */
    protected function rolesIn(Tenant $tenant, User $user): array
    {
        return $this->inTenant($tenant, fn () => $this->membershipOf($tenant, $user)->roleKeys());
    }

    /**
     * Every membership of a person, read the way app.m3een.io reads it: no
     * academy in scope, the person bound as app.user_id.
     *
     * @return Collection<int, Membership>
     */
    protected function allMembershipsOf(User $user): Collection
    {
        return app(DatabaseScope::class)->run(null, fn () => $user->allMemberships(), $user->id);
    }

    protected function host(Tenant $tenant, string $path = '/'): string
    {
        return 'http://'.$tenant->slug.'.'.config('m3een.root_domain').$path;
    }

    protected function central(string $path = '/'): string
    {
        return 'http://app.'.config('m3een.root_domain').$path;
    }

    protected function admin(string $path = '/'): string
    {
        return 'http://admin.'.config('m3een.root_domain').$path;
    }

    protected function apiToken(Tenant $tenant, User $user): string
    {
        return $this->inTenant($tenant, fn () => $user->createToken('test')->plainTextToken);
    }
}
