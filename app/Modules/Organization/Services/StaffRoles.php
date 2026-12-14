<?php

namespace App\Modules\Organization\Services;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Billing\Services\UsageMeter;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RolePermission;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Department;
use Illuminate\Validation\ValidationException;

/**
 * Giving and taking away roles in the academy in scope, for the staff
 * page, invitations and the /api/v1 members endpoints.
 *
 * Rules:
 * - staff.manage everywhere for an academy-wide role, or for the branch
 *   (or department) the role is limited to;
 * - only an owner makes someone an owner, and the last owner stays;
 * - nobody hands out more than they hold: a role may only carry
 *   permissions the person assigning it has, and someone who manages one
 *   branch cannot hand out a role that works across the whole academy;
 * - teacher and staff seats follow the plan.
 */
class StaffRoles
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly MembershipService $memberships,
    ) {}

    /**
     * Checks everything except seats and returns the resolved place.
     *
     * @return array{role: Role, branch_id: string|null, department_id: string|null}
     */
    public function authorize(Membership $current, string $roleKey, ?string $branchId, ?string $departmentId): array
    {
        $role = Role::query()->where('key', $roleKey)->first()
            ?? throw ValidationException::withMessages(['role' => __('This role does not exist in this academy.')]);

        // Ids from the request are looked up inside this academy only, so
        // another academy's branch is simply "not found".
        $branchId = $branchId === null ? null : Branch::query()->whereKey($branchId)->firstOrFail()->id;
        if ($departmentId !== null) {
            $department = Department::query()->whereKey($departmentId)->firstOrFail();
            abort_if($branchId !== null && $department->branch_id !== $branchId, 422, __('This department is not in that branch.'));
            $branchId = $department->branch_id;
            $departmentId = $department->id;
        }

        $everywhere = $this->authorizer->allowsEverywhere($current, 'staff.manage');
        $allowed = $branchId === null
            ? $everywhere
            : $this->authorizer->allows($current, 'staff.manage', ResourceScope::branch($branchId, $departmentId));
        abort_unless($allowed, 403);

        $isOwner = $current->hasRole('owner');
        abort_if($role->key === 'owner' && ! $isOwner, 403);

        if (! $isOwner) {
            $grants = RolePermission::query()->where('role_id', $role->id)->get(['permission_key', 'scope']);
            $mine = $this->authorizer->permissionKeys($current);
            // Managing something includes viewing it (students.manage covers students.view).
            $holds = fn (string $key) => in_array($key, $mine, true)
                || (str_ends_with($key, '.view') && in_array(substr($key, 0, -5).'.manage', $mine, true));

            if ($grants->contains(fn ($g) => ! $holds($g->permission_key))) {
                abort(403, __('You cannot give a role with permissions you do not have yourself.'));
            }
            if (! $everywhere && $grants->contains(fn ($g) => $g->scope === 'all')) {
                abort(403, __('This role works across the whole academy; only someone who manages all staff can give it.'));
            }
        }

        return ['role' => $role, 'branch_id' => $branchId, 'department_id' => $departmentId];
    }

    public function assign(Membership $current, Membership $target, string $roleKey, ?string $branchId = null, ?string $departmentId = null): MembershipRole
    {
        $place = $this->authorize($current, $roleKey, $branchId, $departmentId);
        $this->ensureSeat($target, $roleKey);

        return $this->memberships->assign($target, $roleKey, $place['branch_id'], $place['department_id']);
    }

    public function remove(Membership $current, MembershipRole $assignment): void
    {
        $allowed = $assignment->branch_id === null
            ? $this->authorizer->allowsEverywhere($current, 'staff.manage')
            : $this->authorizer->allows($current, 'staff.manage', ResourceScope::branch($assignment->branch_id, $assignment->department_id));
        abort_unless($allowed, 403);

        $role = Role::query()->findOrFail($assignment->role_id);
        if ($role->key === 'owner') {
            abort_unless($current->hasRole('owner'), 403);
            // An academy always keeps at least one owner.
            abort_if(MembershipRole::query()->where('role_id', $role->id)->count() <= 1, 422, __('An academy needs at least one owner.'));
        }

        $assignment->delete();
    }

    /** Teacher and other staff seats on the plan (the owner is free). */
    public function ensureSeat(?Membership $target, string $roleKey): void
    {
        $seat = match (true) {
            $roleKey === 'teacher' => ['max_teachers', ['teacher']],
            ! in_array($roleKey, UsageMeter::NOT_STAFF_SEATS, true) => ['max_staff', null],
            default => null,
        };

        if ($seat === null) {
            return;
        }

        $held = $target?->roleKeys() ?? [];
        $alreadySeated = $seat[1] === null
            ? array_diff($held, UsageMeter::NOT_STAFF_SEATS) !== []
            : array_intersect($held, $seat[1]) !== [];
        if (in_array('owner', $held, true) || $alreadySeated) {
            return;
        }

        app(Entitlements::class)->ensureRoom($seat[0]);
    }
}
