<?php

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Mail\InvitationMail;
use App\Modules\Organization\Models\Invitation;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Staff, invitations and custom roles (phase 7). Nobody hands out more
 * than they hold, branch managers stay inside their branch, the plan's
 * seats count, and only the owner can hold the owner-only permissions.
 */
class StaffAndRolesTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->onPlan($this->academy('alpha'), 'business');
    }

    public function test_an_invitation_is_accepted_by_the_invited_address_only(): void
    {
        $owner = $this->ownerOf($this->a);
        $branch = $this->branch($this->a);

        $this->actingAs($owner)->post($this->host($this->a, '/manage/staff/invitations'), ['email' => 'New.Teacher@Example.com', 'role' => 'teacher', 'branch_id' => $branch->id])
            ->assertSessionHasNoErrors();

        $url = null;
        Mail::assertQueued(InvitationMail::class, function (InvitationMail $mail) use (&$url) {
            $url = $mail->acceptUrl;

            return $mail->hasTo('new.teacher@example.com');
        });
        $this->assertStringStartsWith('http://alpha.', $url);
        $path = parse_url($url, PHP_URL_PATH);
        $this->assertSame('new.teacher@example.com', $this->inTenant($this->a, fn () => Invitation::query()->sole()->email));
        // Only a hash of the token is stored.
        $this->assertNotSame(basename($path), $this->inTenant($this->a, fn () => Invitation::query()->sole()->token_hash));

        $stranger = User::factory()->create(['email' => 'someone@example.com']);
        $this->actingAs($stranger)->get($this->host($this->a, $path))->assertOk()->assertInertia(fn ($p) => $p->where('emailMatches', false));
        $this->actingAs($stranger)->post($this->host($this->a, $path))->assertSessionHasErrors('invitation');

        $invited = User::factory()->create(['email' => 'new.teacher@example.com']);
        $this->actingAs($invited)->post($this->host($this->a, $path))->assertRedirect();
        $this->assertSame(['teacher'], $this->rolesIn($this->a, $invited));
        $this->assertSame($branch->id, $this->inTenant($this->a, fn () => MembershipRole::query()->where('membership_id', $this->membershipOf($this->a, $invited)->id)->value('branch_id')));

        // Used once.
        $this->actingAs($invited)->post($this->host($this->a, $path))->assertSessionHasErrors('invitation');
        $this->actingAs($invited)->get($this->host($this->a, '/invitations/not-a-real-token'))->assertNotFound();
    }

    public function test_invitations_expire_and_can_be_revoked(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->post($this->host($this->a, '/manage/staff/invitations'), ['email' => 'late@example.com', 'role' => 'accountant']);
        $url = null;
        Mail::assertQueued(InvitationMail::class, function (InvitationMail $m) use (&$url) {
            $url = $m->acceptUrl;

            return true;
        });

        $this->travel(8)->days();
        $late = User::factory()->create(['email' => 'late@example.com']);
        $this->actingAs($late)->post($this->host($this->a, parse_url($url, PHP_URL_PATH)))->assertSessionHasErrors('invitation');
        $this->assertSame('expired', $this->inTenant($this->a, fn () => Invitation::query()->sole()->state()));

        $this->travelBack();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/staff/invitations'), ['email' => 'second@example.com', 'role' => 'accountant']);
        $second = $this->inTenant($this->a, fn () => Invitation::query()->where('email', 'second@example.com')->sole());
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/staff/invitations/'.$second->id))->assertRedirect();
        $this->assertSame('revoked', $this->inTenant($this->a, fn () => $second->fresh()->state()));
    }

    public function test_staff_seats_follow_the_plan(): void
    {
        $trial = $this->academy('trialacademy');
        $owner = $this->ownerOf($trial);

        // The free trial has no seat for other staff (max_staff = 0).
        $this->actingAs($owner)->post($this->host($trial, '/manage/staff/invitations'), ['email' => 'acc@example.com', 'role' => 'accountant'])
            ->assertSessionHasErrors('billing');
        Mail::assertNothingQueued();
    }

    public function test_a_branch_manager_cannot_hand_out_more_than_they_hold(): void
    {
        $mine = $this->branch($this->a);
        $other = $this->branch($this->a);
        $manager = $this->member($this->a, 'branch_manager', User::factory()->withTwoFactor()->create(), $mine->id);
        $personUser = $this->member($this->a, 'student');
        $person = $this->membershipOf($this->a, $personUser);
        $staffPath = '/manage/staff/'.$person->id.'/roles';

        // Academy-wide or stronger roles: refused, even limited to their branch.
        $this->actingAs($manager)->post($this->host($this->a, $staffPath), ['role' => 'academy_admin', 'branch_id' => $mine->id])->assertForbidden();
        $this->actingAs($manager)->post($this->host($this->a, $staffPath), ['role' => 'owner', 'branch_id' => $mine->id])->assertForbidden();
        $this->actingAs($manager)->post($this->host($this->a, $staffPath), ['role' => 'accountant', 'branch_id' => $mine->id])->assertForbidden();
        // Another branch, or no branch: refused.
        $this->actingAs($manager)->post($this->host($this->a, $staffPath), ['role' => 'teacher', 'branch_id' => $other->id])->assertForbidden();
        $this->actingAs($manager)->post($this->host($this->a, $staffPath), ['role' => 'teacher'])->assertForbidden();
        // Teacher in their own branch: allowed.
        $this->actingAs($manager)->post($this->host($this->a, $staffPath), ['role' => 'teacher', 'branch_id' => $mine->id])->assertSessionHasNoErrors();
        $this->assertContains('teacher', $this->rolesIn($this->a, $personUser));

        // The staff page lists only their branch.
        $this->actingAs($manager)->get($this->host($this->a, '/manage/staff'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('everywhere', false)->has('branches', 1));
    }

    public function test_owner_rules(): void
    {
        $owner = $this->ownerOf($this->a);
        $admin = $this->member($this->a, 'academy_admin', User::factory()->withTwoFactor()->create());
        $ownerMembership = $this->membershipOf($this->a, $owner);
        $ownerAssignment = $this->inTenant($this->a, fn () => MembershipRole::query()->where('membership_id', $ownerMembership->id)->sole());
        $person = $this->membershipOf($this->a, $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create()));

        // Only an owner makes an owner, and the last owner stays.
        $this->actingAs($admin)->post($this->host($this->a, '/manage/staff/'.$person->id.'/roles'), ['role' => 'owner'])->assertForbidden();
        $this->actingAs($admin)->delete($this->host($this->a, '/manage/staff/'.$ownerMembership->id.'/roles/'.$ownerAssignment->id))->assertForbidden();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/staff/'.$ownerMembership->id.'/roles/'.$ownerAssignment->id))->assertStatus(422);
        // Nobody suspends themselves, and an admin cannot suspend the owner.
        $this->actingAs($owner)->put($this->host($this->a, '/manage/staff/'.$ownerMembership->id.'/status'), ['suspended' => true])->assertStatus(422);
        $this->actingAs($admin)->put($this->host($this->a, '/manage/staff/'.$ownerMembership->id.'/status'), ['suspended' => true])->assertForbidden();
        $this->actingAs($admin)->put($this->host($this->a, '/manage/staff/'.$person->id.'/status'), ['suspended' => true])->assertRedirect();
        $this->assertSame('suspended', $this->inTenant($this->a, fn () => $person->fresh()->status));
    }

    public function test_custom_roles(): void
    {
        $owner = $this->ownerOf($this->a);
        $admin = $this->member($this->a, 'academy_admin', User::factory()->withTwoFactor()->create());

        // Roles are the owner's (roles.manage is owner-only).
        $this->actingAs($admin)->get($this->host($this->a, '/manage/roles'))->assertForbidden();
        $this->actingAs($owner)->get($this->host($this->a, '/manage/roles'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('catalog', fn ($c) => collect($c)->firstWhere('key', 'gateways.manage')['locked'] === true));

        $this->actingAs($owner)->post($this->host($this->a, '/manage/roles'), ['key' => 'registrar', 'name' => ['en' => 'Registrar', 'ar' => 'المسجل'], 'copy_from' => 'academy_admin'])
            ->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/roles'), ['key' => 'teacher', 'name' => ['en' => 'Teacher 2']])->assertSessionHasErrors('key');
        $role = $this->inTenant($this->a, fn () => Role::query()->where('key', 'registrar')->sole());
        $copied = $this->inTenant($this->a, fn () => $role->permissions()->pluck('permission_key')->all());
        $this->assertContains('students.manage', $copied);
        $this->assertNotContains('support_access.approve', $copied);

        $this->actingAs($owner)->put($this->host($this->a, '/manage/roles/'.$role->id), ['permissions' => ['gateways.manage' => 'all']])->assertSessionHasErrors('permissions');
        $this->actingAs($owner)->put($this->host($this->a, '/manage/roles/'.$role->id), ['permissions' => ['platform.configure' => 'all']])->assertSessionHasErrors('permissions');
        $this->actingAs($owner)->put($this->host($this->a, '/manage/roles/'.$role->id), ['permissions' => ['students.view' => 'branch', 'reports.view' => 'branch']])->assertSessionHasNoErrors();
        $this->assertSame(['reports.view' => 'branch', 'students.view' => 'branch'], $this->inTenant($this->a, fn () => $role->permissions()->orderBy('permission_key')->pluck('scope', 'permission_key')->all()));

        $ownerRole = $this->inTenant($this->a, fn () => Role::query()->where('key', 'owner')->sole());
        $this->actingAs($owner)->put($this->host($this->a, '/manage/roles/'.$ownerRole->id), ['permissions' => []])->assertForbidden();
        $teacherRole = $this->inTenant($this->a, fn () => Role::query()->where('key', 'teacher')->sole());
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/roles/'.$teacherRole->id))->assertForbidden();

        // A custom role counts as a staff seat and can be removed once nobody holds it.
        $person = $this->membershipOf($this->a, $this->member($this->a, 'student'));
        $this->actingAs($owner)->post($this->host($this->a, '/manage/staff/'.$person->id.'/roles'), ['role' => 'registrar'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/roles/'.$role->id))->assertSessionHasErrors('role');
        $assignment = $this->inTenant($this->a, fn () => MembershipRole::query()->where('role_id', $role->id)->sole());
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/staff/'.$person->id.'/roles/'.$assignment->id))->assertRedirect();
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/roles/'.$role->id))->assertSessionHasNoErrors();
    }
}
