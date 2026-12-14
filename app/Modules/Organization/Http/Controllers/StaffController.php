<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Invitation;
use App\Modules\Organization\Services\Invitations;
use App\Modules\Organization\Services\StaffRoles;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/staff on an academy's host (staff.manage): who works in the
 * academy, in which role and branch; invitations by e-mail; giving and
 * removing roles; suspending a member. A branch manager sees and manages
 * only the people of their own branches.
 */
class StaffController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->me($request);
        $branchIds = $this->authorizer->branchIds($me, 'staff.manage');
        $locale = app()->getLocale();

        $members = $this->visible($me)
            ->with(['user:id,name,email', 'roleAssignments.role:id,key,name'])
            ->whereHas('roleAssignments.role', fn ($q) => $q->whereNotIn('key', ['student', 'parent']))
            ->orderBy('joined_at')
            ->limit(500)
            ->get();

        $branches = Branch::query()->with('departments')
            ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds))
            ->orderBy('created_at')->get();

        return Inertia::render('manage/staff', [
            'members' => $members->map(fn (Membership $m) => [
                'id' => $m->id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'status' => $m->status,
                'self' => $m->id === $me->id,
                'assignments' => $m->roleAssignments->map(fn (MembershipRole $a) => [
                    'id' => $a->id,
                    'role' => $a->role->key,
                    'roleName' => $a->role->label($locale),
                    'branch_id' => $a->branch_id,
                    'department_id' => $a->department_id,
                ])->values(),
            ]),
            'invitations' => Invitation::query()->with('role:id,key,name')
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))
                ->latest()->limit(100)->get()
                ->map(fn (Invitation $i) => [
                    'id' => $i->id,
                    'email' => $i->email,
                    'role' => $i->role->label($locale),
                    'branch_id' => $i->branch_id,
                    'department_id' => $i->department_id,
                    'state' => $i->state(),
                    'expires_at' => $i->expires_at->toIso8601String(),
                ]),
            'roles' => Role::query()->whereNotIn('key', ['student', 'parent'])->orderBy('created_at')->get()
                ->map(fn (Role $r) => ['key' => $r->key, 'name' => $r->label($locale), 'system' => $r->is_system]),
            'branches' => $branches->map(fn (Branch $b) => [
                'id' => $b->id,
                'name' => $b->name,
                'departments' => $b->departments->map(fn ($d) => ['id' => $d->id, 'name' => $d->name]),
            ]),
            'everywhere' => $branchIds === null,
            'isOwner' => $me->hasRole('owner'),
        ]);
    }

    public function invite(Request $request, Invitations $invitations): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'string', 'max:64'],
            'branch_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
        ]);

        $invitations->invite($this->me($request), $data['email'], $data['role'], $data['branch_id'] ?? null, $data['department_id'] ?? null);

        return back()->with('status', 'invitation-sent');
    }

    public function revokeInvitation(Request $request, string $invitation, Invitations $invitations): RedirectResponse
    {
        $me = $this->me($request);
        $branchIds = $this->authorizer->branchIds($me, 'staff.manage');
        $found = Invitation::query()->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds))->findOrFail($invitation);

        $invitations->revoke($found);

        return back();
    }

    public function assign(Request $request, string $membership, StaffRoles $roles): RedirectResponse
    {
        $me = $this->me($request);
        $data = $request->validate([
            'role' => ['required', 'string', 'max:64'],
            'branch_id' => ['nullable', 'uuid'],
            'department_id' => ['nullable', 'uuid'],
        ]);
        $target = Membership::query()->findOrFail($membership);

        $roles->assign($me, $target, $data['role'], $data['branch_id'] ?? null, $data['department_id'] ?? null);

        return back()->with('status', 'role-given');
    }

    public function remove(Request $request, string $membership, string $assignment, StaffRoles $roles): RedirectResponse
    {
        $found = MembershipRole::query()->where('membership_id', $membership)->findOrFail($assignment);
        $roles->remove($this->me($request), $found);

        return back()->with('status', 'role-removed');
    }

    /** Suspends a member (they can no longer use the academy) or restores them. */
    public function status(Request $request, string $membership): RedirectResponse
    {
        $me = $this->me($request);
        abort_unless($this->authorizer->allowsEverywhere($me, 'staff.manage'), 403);
        $data = $request->validate(['suspended' => ['required', 'boolean']]);
        $target = Membership::query()->findOrFail($membership);

        abort_if($target->id === $me->id, 422, __('You cannot suspend yourself.'));
        abort_if($target->hasRole('owner') && ! $me->hasRole('owner'), 403);

        $target->update(['status' => $data['suspended'] ? Membership::STATUS_SUSPENDED : Membership::STATUS_ACTIVE]);

        return back();
    }

    /** @return Builder<Membership> */
    private function visible(Membership $me): Builder
    {
        $branchIds = $this->authorizer->branchIds($me, 'staff.manage');

        return Membership::query()->when($branchIds !== null, fn ($q) => $q->whereHas('roleAssignments', fn ($r) => $r->whereIn('branch_id', $branchIds)));
    }

    private function me(Request $request): Membership
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($this->authorizer->allows($me, 'staff.manage'), 403);

        return $me;
    }
}
