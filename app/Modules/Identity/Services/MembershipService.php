<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Integrations\Services\WebhookPayloads;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Tenancy\TenantContext;

/**
 * Adds people to the academy in scope.
 */
class MembershipService
{
    public function __construct(private readonly TenantContext $context) {}

    /** Joins the academy in scope as a student (self sign-up). */
    public function joinAsStudent(User $user): Membership
    {
        $this->context->require();

        $membership = Membership::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['status' => Membership::STATUS_ACTIVE, 'joined_at' => now()],
        );

        $this->assign($membership, 'student');
        $this->context->forgetMembership();

        if ($membership->wasRecentlyCreated) {
            app(Webhooks::class)->emit('student.joined', WebhookPayloads::member($membership));
        }

        return $membership;
    }

    public function assign(Membership $membership, string $roleKey, ?string $branchId = null, ?string $departmentId = null): MembershipRole
    {
        $role = Role::query()->where('key', $roleKey)->firstOrFail();

        return MembershipRole::query()->firstOrCreate([
            'membership_id' => $membership->id,
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'department_id' => $departmentId,
        ]);
    }
}
