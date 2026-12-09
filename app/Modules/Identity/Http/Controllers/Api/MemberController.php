<?php

namespace App\Modules\Identity\Http\Controllers\Api;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Billing\Services\UsageMeter;
use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Department;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Staff and role assignments (permission staff.manage). Branch managers
 * only see and assign within their own branches.
 */
class MemberController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('staff.manage');
        $branchIds = $this->authorizer->branchIds($this->currentMembership($request), 'staff.manage');

        $members = Membership::query()
            ->with(['user:id,name,email', 'roleAssignments.role:id,key'])
            ->when($branchIds !== null, fn ($q) => $q->whereHas('roleAssignments', fn ($r) => $r->whereIn('branch_id', $branchIds)))
            ->orderBy('created_at')
            ->get();

        return response()->json(['data' => $members->map(fn (Membership $m) => $this->present($m))]);
    }

    public function show(Request $request, Membership $membership): JsonResponse
    {
        $this->authorize('staff.manage');
        $this->ensureVisible($request, $membership);

        return response()->json(['data' => $this->present($membership->load(['user:id,name,email', 'roleAssignments.role:id,key']))]);
    }

    public function assignRole(Request $request, Membership $membership, MembershipService $service): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::exists(Role::class, 'key')->where('tenant_id', $this->context->id())],
            'branch_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
        ]);

        // Ids from the body are looked up inside this academy only, so
        // another academy's branch is simply "not found".
        $branchId = isset($data['branch_id']) ? Branch::query()->whereKey($data['branch_id'])->firstOrFail()->id : null;
        $departmentId = isset($data['department_id']) ? Department::query()->whereKey($data['department_id'])->firstOrFail()->id : null;

        if ($departmentId !== null && $branchId === null) {
            $branchId = Department::query()->findOrFail($departmentId)->branch_id;
        }

        $current = $this->currentMembership($request);

        $allowed = $branchId === null
            ? $this->authorizer->allowsEverywhere($current, 'staff.manage')
            : $this->authorizer->allows($current, 'staff.manage', ResourceScope::branch($branchId, $departmentId));
        abort_unless($allowed, 403);

        // Only the owner can make someone an owner.
        abort_if($data['role'] === 'owner' && ! $current->hasRole('owner'), 403);

        // Seats on the plan: teachers, and other staff (the owner is free).
        $seat = match (true) {
            $data['role'] === 'teacher' => ['max_teachers', ['teacher']],
            in_array($data['role'], UsageMeter::STAFF_ROLES, true) => ['max_staff', UsageMeter::STAFF_ROLES],
            default => null,
        };
        if ($seat !== null && ! $membership->hasRole('owner') && ! array_intersect($membership->roleKeys(), $seat[1])) {
            app(Entitlements::class)->ensureRoom($seat[0]);
        }

        $assignment = $service->assign($membership, $data['role'], $branchId, $departmentId);

        return response()->json(['data' => ['id' => $assignment->id]], 201);
    }

    public function removeRole(Request $request, Membership $membership, MembershipRole $assignment): Response
    {
        abort_unless($assignment->membership_id === $membership->id, 404);

        $current = $this->currentMembership($request);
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

        return response()->noContent();
    }

    private function currentMembership(Request $request): Membership
    {
        return $this->context->membershipFor($request->user()->id) ?? abort(403);
    }

    private function ensureVisible(Request $request, Membership $membership): void
    {
        $branchIds = $this->authorizer->branchIds($this->currentMembership($request), 'staff.manage');

        if ($branchIds !== null && ! $membership->roleAssignments()->whereIn('branch_id', $branchIds)->exists()) {
            abort(404);
        }
    }

    /** @return array<string, mixed> */
    private function present(Membership $m): array
    {
        return [
            'id' => $m->id,
            'status' => $m->status,
            'joined_at' => $m->joined_at?->toIso8601String(),
            'user' => $m->user?->only(['id', 'name', 'email']),
            'roles' => $m->roleAssignments->map(fn (MembershipRole $a) => [
                'assignment_id' => $a->id,
                'role' => $a->role?->key,
                'branch_id' => $a->branch_id,
                'department_id' => $a->department_id,
            ])->values(),
        ];
    }
}
