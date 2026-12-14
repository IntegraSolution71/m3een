<?php

namespace App\Modules\Organization\Services;

use App\Models\User;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Organization\Mail\InvitationMail;
use App\Modules\Organization\Models\Invitation;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff invitations for the academy in scope. The inviter's right to give
 * the role is checked when inviting (StaffRoles), and the seat when the
 * invitation is accepted. Accepting needs a signed-in account with the
 * same, verified e-mail address.
 */
class Invitations
{
    public const int DAYS = 7;

    public function __construct(
        private readonly StaffRoles $roles,
        private readonly MembershipService $memberships,
        private readonly TenantContext $context,
    ) {}

    public function invite(Membership $current, string $email, string $roleKey, ?string $branchId, ?string $departmentId): Invitation
    {
        $email = Str::lower(trim($email));
        $place = $this->roles->authorize($current, $roleKey, $branchId, $departmentId);
        // Refuse early when the plan has no seat left (checked again on accept).
        $existing = Membership::query()->whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$email]))->first();
        $this->roles->ensureSeat($existing, $roleKey);

        $token = Str::random(48);

        $invitation = DB::transaction(function () use ($email, $place, $current, $token) {
            // A new invitation replaces an open one for the same address and role.
            Invitation::query()->where('email', $email)->where('role_id', $place['role']->id)
                ->whereNull('accepted_at')->whereNull('revoked_at')
                ->get()->each(fn (Invitation $i) => $i->update(['revoked_at' => now()]));

            return Invitation::query()->create([
                'email' => $email,
                'role_id' => $place['role']->id,
                'branch_id' => $place['branch_id'],
                'department_id' => $place['department_id'],
                'token_hash' => hash('sha256', $token),
                'invited_by' => $current->id,
                'expires_at' => now()->addDays(self::DAYS),
            ]);
        });

        $tenant = $this->context->require();
        Mail::to($email)->queue(new InvitationMail(
            $place['role']->label($tenant->default_locale),
            $tenant->url('/invitations/'.$token),
            (string) $current->user?->name,
        ));

        return $invitation;
    }

    public function findByToken(string $token): ?Invitation
    {
        return Invitation::query()->where('token_hash', hash('sha256', $token))->first();
    }

    public function accept(Invitation $invitation, User $user): Membership
    {
        if (! $invitation->isOpen()) {
            throw ValidationException::withMessages(['invitation' => __('This invitation is no longer valid.')]);
        }
        if (Str::lower($user->email) !== $invitation->email || $user->email_verified_at === null) {
            throw ValidationException::withMessages(['invitation' => __('This invitation was sent to another e-mail address.')]);
        }

        return DB::transaction(function () use ($invitation, $user) {
            $membership = Membership::query()->firstOrCreate(
                ['user_id' => $user->id],
                ['status' => Membership::STATUS_ACTIVE, 'joined_at' => now(), 'invited_by' => $invitation->invited_by],
            );
            abort_if($membership->status === Membership::STATUS_SUSPENDED, 403);

            $role = Role::query()->findOrFail($invitation->role_id);
            $this->roles->ensureSeat($membership, $role->key);
            $this->memberships->assign($membership, $role->key, $invitation->branch_id, $invitation->department_id);

            $invitation->update(['accepted_at' => now(), 'accepted_membership_id' => $membership->id]);
            $this->context->forgetMembership();

            return $membership;
        });
    }

    public function revoke(Invitation $invitation): void
    {
        if ($invitation->isOpen()) {
            $invitation->update(['revoked_at' => now()]);
        }
    }
}
