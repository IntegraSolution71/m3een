<?php

namespace App\Modules\Tenancy\Services;

use App\Models\User;
use App\Modules\Billing\Services\SubscriptionLifecycle;
use App\Modules\Branding\Services\AcademyDefaults;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RolePermission;
use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDomain;
use Illuminate\Support\Str;

/**
 * Creates an academy: the tenant row, its name.m3een.io subdomain, its
 * default roles copied from config/m3een/roles.php, its branding and
 * starter pages, and the owner's membership. All of it runs inside the
 * new academy's own scope, so row-level security checks every insert.
 */
class TenantProvisioner
{
    public function __construct(
        private readonly DatabaseScope $scope,
        private readonly AcademyDefaults $defaults,
        private readonly SubscriptionLifecycle $billing,
    ) {}

    /**
     * @param  array{name: string, slug: string, type: string, default_locale?: string, timezone?: string}  $data
     */
    public function provision(User $owner, array $data): Tenant
    {
        $tenant = new Tenant([
            'type' => $data['type'],
            'slug' => Str::lower($data['slug']),
            'name' => $data['name'],
            'status' => 'trial',
            'default_locale' => $data['default_locale'] ?? 'ar',
            'timezone' => $data['timezone'] ?? 'Africa/Cairo',
        ]);
        $tenant->id = $tenant->newUniqueId();

        return $this->scope->run($tenant, function () use ($tenant, $owner) {
            $tenant->save();

            TenantDomain::query()->create([
                'host' => $tenant->slug.'.'.config('m3een.root_domain'),
                'kind' => TenantDomain::KIND_SUBDOMAIN,
                'dns_status' => 'active',
                'cert_status' => 'active',
                'is_primary' => true,
                'verified_at' => now(),
            ]);

            $roles = $this->createDefaultRoles($tenant);

            $this->defaults->create($tenant);

            $membership = Membership::query()->create([
                'user_id' => $owner->id,
                'status' => Membership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);

            MembershipRole::query()->create([
                'membership_id' => $membership->id,
                'role_id' => $roles['owner']->id,
            ]);

            // Every academy starts on the free trial (phase 6).
            $this->billing->startTrial($tenant);

            return $tenant;
        }, $owner->id);
    }

    /** @return array<string, Role> */
    public function createDefaultRoles(Tenant $tenant): array
    {
        $roles = [];

        foreach (config('m3een.roles.academy') as $key => $definition) {
            if (! in_array($tenant->type, $definition['for'], true)) {
                continue;
            }

            $role = Role::query()->create([
                'key' => $key,
                'name' => $definition['name'],
                'is_system' => true,
            ]);

            foreach ($definition['permissions'] as $permission => $scope) {
                RolePermission::query()->create([
                    'role_id' => $role->id,
                    'permission_key' => $permission,
                    'scope' => $scope,
                ]);
            }

            $roles[$key] = $role;
        }

        return $roles;
    }
}
