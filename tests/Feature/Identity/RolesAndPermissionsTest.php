<?php

namespace Tests\Feature\Identity;

use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The roles and permissions matrix (architecture doc v0.1) and its scopes.
 */
class RolesAndPermissionsTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_default_roles_match_the_matrix_configuration(): void
    {
        $a = $this->academy('alpha');

        $stored = $this->inTenant($a, fn () => Role::query()->with('permissions')->get()
            ->mapWithKeys(fn (Role $r) => [$r->key => $r->permissions->pluck('scope', 'permission_key')->sortKeys()->all()])
            ->all());

        foreach (config('m3een.roles.academy') as $key => $definition) {
            $expected = $definition['permissions'];
            ksort($expected);
            $this->assertSame($expected, $stored[$key], "Role {$key} differs from the matrix.");
        }
    }

    public function test_spot_checks_against_the_matrix(): void
    {
        $a = $this->academy('alpha');
        $allows = function (string $role, string $permission, ?ResourceScope $scope = null) use ($a): bool {
            $user = $this->member($a, $role);

            return $this->inTenant($a, fn () => app(Authorizer::class)->allows($this->membershipOf($a, $user), $permission, $scope));
        };

        // Payment gateway accounts: owner yes, academy admin no, accountant view.
        $this->assertTrue($allows('owner', 'gateways.manage'));
        $this->assertFalse($allows('academy_admin', 'gateways.manage'));
        $this->assertFalse($allows('academy_admin', 'gateways.view'));
        $this->assertTrue($allows('accountant', 'gateways.view'));
        $this->assertFalse($allows('accountant', 'gateways.manage'));

        // Audit log: owner and academy admin only.
        $this->assertTrue($allows('academy_admin', 'audit.view'));
        $this->assertFalse($allows('teacher', 'audit.view'));
        $this->assertFalse($allows('student', 'audit.view'));

        // Approve Bedaya support access: owner only.
        $this->assertTrue($allows('owner', 'support_access.approve'));
        $this->assertFalse($allows('academy_admin', 'support_access.approve'));

        // Refunds: accountant approves, support staff only requests.
        $this->assertTrue($allows('accountant', 'refunds.approve'));
        $this->assertFalse($allows('support_staff', 'refunds.approve'));
        $this->assertTrue($allows('support_staff', 'refunds.request'));

        // Teachers may not publish by default ("Own, if the academy allows").
        $this->assertFalse($allows('teacher', 'courses.publish'));
    }

    public function test_own_self_and_children_scopes(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $student = $this->member($a, 'student');
        $otherStudent = $this->member($a, 'student');
        $parent = $this->member($a, 'parent');

        [$t, $s, $o, $p] = array_map(fn ($u) => $this->membershipOf($a, $u), [$teacher, $student, $otherStudent, $parent]);
        $this->inTenant($a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $p->id, 'student_membership_id' => $s->id, 'verified_at' => now(),
        ]));

        $this->inTenant($a, function () use ($t, $s, $o, $p) {
            $auth = app(Authorizer::class);

            $this->assertTrue($auth->allows($t, 'courses.edit', new ResourceScope(ownerMembershipId: $t->id)));
            $this->assertFalse($auth->allows($t, 'courses.edit', new ResourceScope(ownerMembershipId: $o->id)));

            $this->assertTrue($auth->allows($s, 'results.view', ResourceScope::subject($s->id)));
            $this->assertFalse($auth->allows($s, 'results.view', ResourceScope::subject($o->id)));

            $this->assertTrue($auth->allows($p, 'results.view', ResourceScope::subject($s->id)));
            $this->assertFalse($auth->allows($p, 'results.view', ResourceScope::subject($o->id)));
        });
    }

    public function test_a_branch_manager_works_only_inside_their_branch(): void
    {
        $a = $this->academy('alpha');
        $cairo = $this->branch($a, ['name' => ['en' => 'Cairo']]);
        $alex = $this->branch($a, ['name' => ['en' => 'Alexandria']]);
        $manager = $this->member($a, 'branch_manager', branchId: $cairo->id);
        $token = $this->apiToken($a, $manager);

        $this->withToken($token)->getJson($this->host($a, '/api/v1/branches'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $cairo->id);

        $this->withToken($token)->patchJson($this->host($a, "/api/v1/branches/{$cairo->id}"), ['phone' => '+20 3 000'])->assertOk();
        $this->withToken($token)->patchJson($this->host($a, "/api/v1/branches/{$alex->id}"), ['phone' => '+20 3 000'])->assertForbidden();
        $this->withToken($token)->postJson($this->host($a, '/api/v1/branches'), ['name' => ['en' => 'New']])->assertForbidden();
        $this->withToken($token)->deleteJson($this->host($a, "/api/v1/branches/{$cairo->id}"))->assertForbidden();

        // Staff assignments: only inside the branch, never academy-wide.
        $newcomer = $this->membershipOf($a, $this->member($a, 'student'));
        $this->withToken($token)->postJson($this->host($a, "/api/v1/members/{$newcomer->id}/roles"), ['role' => 'teacher', 'branch_id' => $cairo->id])->assertCreated();
        $this->withToken($token)->postJson($this->host($a, "/api/v1/members/{$newcomer->id}/roles"), ['role' => 'teacher', 'branch_id' => $alex->id])->assertForbidden();
        $this->withToken($token)->postJson($this->host($a, "/api/v1/members/{$newcomer->id}/roles"), ['role' => 'teacher'])->assertForbidden();
    }

    public function test_people_without_staff_rights_cannot_manage_members(): void
    {
        $a = $this->academy('alpha');

        foreach (['teacher', 'accountant', 'student', 'parent'] as $role) {
            $token = $this->apiToken($a, $this->member($a, $role));
            $this->withToken($token)->getJson($this->host($a, '/api/v1/members'))->assertForbidden();
            $this->withToken($token)->getJson($this->host($a, '/api/v1/branches'))->assertForbidden();
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_only_an_owner_can_make_an_owner_and_the_last_owner_stays(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $admin = $this->member($a, 'academy_admin');
        $someone = $this->membershipOf($a, $this->member($a, 'student'));
        $ownerMembership = $this->membershipOf($a, $owner);

        $this->withToken($this->apiToken($a, $admin))
            ->postJson($this->host($a, "/api/v1/members/{$someone->id}/roles"), ['role' => 'owner'])
            ->assertForbidden();
        $this->app['auth']->forgetGuards();

        $ownerToken = $this->apiToken($a, $owner);
        $assignment = $this->inTenant($a, fn () => MembershipRole::query()->where('membership_id', $ownerMembership->id)->firstOrFail());

        $this->withToken($ownerToken)
            ->deleteJson($this->host($a, "/api/v1/members/{$ownerMembership->id}/roles/{$assignment->id}"))
            ->assertStatus(422);

        $this->withToken($ownerToken)
            ->postJson($this->host($a, "/api/v1/members/{$someone->id}/roles"), ['role' => 'owner'])
            ->assertCreated();
    }

    public function test_the_api_reports_the_callers_roles_and_permissions(): void
    {
        $a = $this->academy('alpha');
        $student = $this->member($a, 'student');

        $this->withToken($this->apiToken($a, $student))
            ->getJson($this->host($a, '/api/v1/me'))
            ->assertOk()
            ->assertJsonPath('data.membership.roles', ['student'])
            ->assertJsonPath('data.academy.slug', 'alpha');
    }
}
