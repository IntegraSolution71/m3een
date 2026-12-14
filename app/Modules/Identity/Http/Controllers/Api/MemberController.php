<?php

namespace App\Modules\Identity\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Services\StaffRoles;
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

    public function assignRole(Request $request, Membership $membership, StaffRoles $roles): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', 'string', Rule::exists(Role::class, 'key')->where('tenant_id', $this->context->id())],
            'branch_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
        ]);

        $assignment = $roles->assign($this->currentMembership($request), $membership, $data['role'], $data['branch_id'] ?? null, $data['department_id'] ?? null);

        return response()->json(['data' => ['id' => $assignment->id]], 201);
    }

    public function removeRole(Request $request, Membership $membership, MembershipRole $assignment, StaffRoles $roles): Response
    {
        abort_unless($assignment->membership_id === $membership->id, 404);

        $roles->remove($this->currentMembership($request), $assignment);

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
