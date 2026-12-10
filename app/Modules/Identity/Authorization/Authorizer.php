<?php

namespace App\Modules\Identity\Authorization;

use App\Models\User;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Organization\Models\Department;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Decides whether a membership may perform an action, from the roles it
 * holds in the academy in scope. Roles are data (role_permissions), so an
 * academy's custom roles work the same way as the defaults.
 */
class Authorizer
{
    /** @var array<string, list<Grant>> */
    private array $cache = [];

    public function __construct(private readonly TenantContext $context) {}

    /** @return list<Grant> */
    public function grants(Membership $membership): array
    {
        if ($membership->tenant_id !== $this->context->id() || ! $membership->isActive()) {
            return [];
        }

        return $this->cache[$membership->id] ??= array_values(DB::table('membership_roles as mr')
            ->join('role_permissions as rp', function ($join) {
                $join->on('rp.role_id', '=', 'mr.role_id')->on('rp.tenant_id', '=', 'mr.tenant_id');
            })
            ->where('mr.tenant_id', $membership->tenant_id)
            ->where('mr.membership_id', $membership->id)
            ->get(['rp.permission_key', 'rp.scope', 'mr.branch_id', 'mr.department_id'])
            ->map(fn ($row) => new Grant($row->permission_key, $row->scope, $row->branch_id, $row->department_id))
            ->all());
    }

    /** @return list<string> */
    public function permissionKeys(Membership $membership): array
    {
        return array_values(array_unique(array_map(fn (Grant $g) => $g->permission, $this->grants($membership))));
    }

    public function allows(?Membership $membership, string $permission, ?ResourceScope $resource = null): bool
    {
        if ($membership === null) {
            return false;
        }

        foreach ($this->grants($membership) as $grant) {
            if ($grant->permission === $permission && $this->grantCovers($membership, $grant, $resource)) {
                return true;
            }
        }

        return false;
    }

    /** True only for a grant that covers the whole academy (scope "all"). */
    public function allowsEverywhere(?Membership $membership, string $permission): bool
    {
        if ($membership === null) {
            return false;
        }

        foreach ($this->grants($membership) as $grant) {
            if ($grant->permission === $permission && $grant->scope === 'all') {
                return true;
            }
        }

        return false;
    }

    /**
     * Branch ids a list should be limited to: null means every branch.
     * An empty list means the membership has no access at all.
     *
     * @return list<string>|null
     */
    public function branchIds(Membership $membership, string $permission): ?array
    {
        $branchIds = [];

        foreach ($this->grants($membership) as $grant) {
            if ($grant->permission !== $permission) {
                continue;
            }

            if ($grant->scope === 'all') {
                return null;
            }

            if ($grant->scope === 'branch') {
                $branchId = $grant->branchId ?? ($grant->departmentId ? $this->branchOfDepartment($grant->departmentId) : null);

                if ($branchId !== null) {
                    $branchIds[] = $branchId;
                }
            }
        }

        return array_values(array_unique($branchIds));
    }

    public function platformAllows(User $user, string $permission): bool
    {
        /** @var PlatformStaff|null $staff */
        $staff = PlatformStaff::query()->find($user->id);

        return $staff !== null && in_array($permission, $staff->permissionKeys(), true);
    }

    public function flush(): void
    {
        $this->cache = [];
    }

    private function grantCovers(Membership $membership, Grant $grant, ?ResourceScope $resource): bool
    {
        // With no record given, the question is "may they do this at all";
        // list endpoints then narrow results with branchIds() and friends.
        if ($resource === null) {
            return true;
        }

        return match ($grant->scope) {
            'all' => true,
            'branch' => $this->coversBranch($grant, $resource),
            'own' => $resource->ownerMembershipId === $membership->id,
            'assigned' => in_array($membership->id, $resource->assignedMembershipIds, true),
            'self' => ($resource->subjectMembershipId ?? $resource->ownerMembershipId) === $membership->id,
            'children' => $resource->subjectMembershipId !== null && GuardianLink::query()
                ->where('parent_membership_id', $membership->id)
                ->where('student_membership_id', $resource->subjectMembershipId)
                ->whereNotNull('verified_at')
                ->exists(),
            default => false,
        };
    }

    private function coversBranch(Grant $grant, ResourceScope $resource): bool
    {
        if ($grant->departmentId !== null) {
            return $resource->departmentId === $grant->departmentId;
        }

        return $grant->branchId !== null && $resource->branchId === $grant->branchId;
    }

    private function branchOfDepartment(string $departmentId): ?string
    {
        return Department::query()->whereKey($departmentId)->value('branch_id');
    }
}
