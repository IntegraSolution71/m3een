<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Department;
use App\Modules\Organization\Services\StaffRoles;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/organization on an institution's host: branches and their
 * departments (branches.manage). Owners and academy admins manage every
 * branch; a branch manager edits only their own branches and departments.
 * Creating or removing a branch needs the permission academy-wide.
 */
class OrganizationController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $branchIds = $this->authorizer->branchIds($me, 'branches.manage');

        $branches = Branch::query()
            ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))
            ->with(['departments' => fn ($q) => $q->orderBy('created_at')])
            ->orderBy('created_at')
            ->get();

        $staff = MembershipRole::query()->whereNotNull('branch_id')->whereIn('branch_id', $branches->pluck('id'))
            ->selectRaw('branch_id, count(DISTINCT membership_id) AS n')->groupBy('branch_id')->pluck('n', 'branch_id');

        return Inertia::render('manage/organization', [
            'branches' => $branches->map(fn (Branch $b) => [
                ...$b->only(['id', 'name', 'address', 'phone', 'manager_membership_id']),
                'manager' => $b->manager_membership_id === null ? null : Membership::query()->with('user:id,name')->find($b->manager_membership_id)?->user?->name,
                'staff' => (int) ($staff[$b->id] ?? 0),
                'departments' => $b->departments->map(fn (Department $d) => $d->only(['id', 'name'])),
            ]),
            'canCreate' => $this->authorizer->allowsEverywhere($me, 'branches.manage'),
            'people' => $this->authorizer->allowsEverywhere($me, 'branches.manage')
                ? Membership::query()->with('user:id,name,email')->where('status', Membership::STATUS_ACTIVE)
                    ->whereHas('roleAssignments.role', fn ($q) => $q->whereNotIn('key', ['student', 'parent']))
                    ->get()->map(fn (Membership $m) => ['id' => $m->id, 'name' => $m->user?->name, 'email' => $m->user?->email])
                : [],
        ]);
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        abort_unless($this->authorizer->allowsEverywhere($this->me($request), 'branches.manage'), 403);
        Branch::query()->create($this->validateBranch($request));

        return back()->with('status', 'branch-saved');
    }

    public function updateBranch(Request $request, string $branch, StaffRoles $roles): RedirectResponse
    {
        $me = $this->me($request);
        $found = Branch::query()->findOrFail($branch);
        abort_unless($this->authorizer->allows($me, 'branches.manage', ResourceScope::branch($found->id)), 403);

        $data = $this->validateBranch($request);
        $managerChange = $request->has('manager_membership_id');
        if ($managerChange) {
            // Choosing the manager is for academy-wide administrators only.
            abort_unless($this->authorizer->allowsEverywhere($me, 'branches.manage'), 403);
            $managerId = $request->input('manager_membership_id');
            $manager = is_string($managerId) ? Membership::query()->whereKey($managerId)->firstOrFail() : null;
            $data['manager_membership_id'] = $manager?->id;
            if ($manager !== null) {
                // The manager also gets the branch manager role for this branch.
                $roles->assign($me, $manager, 'branch_manager', $found->id);
            }
        }

        $found->update($data);

        return back()->with('status', 'branch-saved');
    }

    public function destroyBranch(Request $request, string $branch): RedirectResponse
    {
        abort_unless($this->authorizer->allowsEverywhere($this->me($request), 'branches.manage'), 403);
        $found = Branch::query()->findOrFail($branch);

        if (MembershipRole::query()->where('branch_id', $found->id)->exists()) {
            throw ValidationException::withMessages(['branch' => __('Move or remove the staff of this branch first.')]);
        }

        $found->departments()->get()->each->delete();
        $found->delete();

        return back()->with('status', 'branch-removed');
    }

    public function storeDepartment(Request $request, string $branch): RedirectResponse
    {
        $found = Branch::query()->findOrFail($branch);
        abort_unless($this->authorizer->allows($this->me($request), 'branches.manage', ResourceScope::branch($found->id)), 403);

        $found->departments()->create(['name' => $this->validateName($request)]);

        return back()->with('status', 'department-saved');
    }

    public function updateDepartment(Request $request, string $department): RedirectResponse
    {
        $found = Department::query()->findOrFail($department);
        abort_unless($this->authorizer->allows($this->me($request), 'branches.manage', ResourceScope::branch($found->branch_id)), 403);

        $found->update(['name' => $this->validateName($request)]);

        return back()->with('status', 'department-saved');
    }

    public function destroyDepartment(Request $request, string $department): RedirectResponse
    {
        $found = Department::query()->findOrFail($department);
        abort_unless($this->authorizer->allows($this->me($request), 'branches.manage', ResourceScope::branch($found->branch_id)), 403);

        if (MembershipRole::query()->where('department_id', $found->id)->exists()) {
            throw ValidationException::withMessages(['department' => __('Move or remove the staff of this department first.')]);
        }

        $found->delete();

        return back()->with('status', 'department-removed');
    }

    /** @return array<string, mixed> */
    private function validateBranch(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'array'],
            'name.ar' => ['nullable', 'string', 'max:120', 'required_without:name.en'],
            'name.en' => ['nullable', 'string', 'max:120', 'required_without:name.ar'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'manager_membership_id' => ['sometimes', 'nullable', 'uuid'],
        ]);
        unset($data['manager_membership_id']);
        $data['name'] = array_filter($data['name'], fn ($v) => is_string($v) && $v !== '');

        return $data;
    }

    /** @return array<string, string> */
    private function validateName(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'array'],
            'name.ar' => ['nullable', 'string', 'max:120', 'required_without:name.en'],
            'name.en' => ['nullable', 'string', 'max:120', 'required_without:name.ar'],
        ]);

        return array_filter($data['name'], fn ($v) => is_string($v) && $v !== '');
    }

    private function me(Request $request): Membership
    {
        abort_unless($this->context->require()->type === Tenant::TYPE_INSTITUTION, 404);
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->authorizer->allows($me, 'branches.manage'), 403);

        return $me;
    }
}
