<?php

namespace Tests\Feature\Organization;

use App\Models\User;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Department;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Institutions (phase 7): branches and departments on /manage/organization.
 * Academy-wide administrators create and remove branches and choose their
 * managers; a branch manager edits only their own branch.
 */
class InstitutionStructureTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->onPlan($this->academy('alpha'), 'business');
    }

    public function test_the_owner_builds_branches_and_departments(): void
    {
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->post($this->host($this->a, '/manage/organization/branches'), ['name' => ['ar' => 'فرع المعادي', 'en' => 'Maadi'], 'address' => 'Road 9'])
            ->assertSessionHasNoErrors();
        $branch = $this->inTenant($this->a, fn () => Branch::query()->sole());

        $this->actingAs($owner)->post($this->host($this->a, '/manage/organization/branches/'.$branch->id.'/departments'), ['name' => ['en' => 'Languages']])
            ->assertSessionHasNoErrors();
        $department = $this->inTenant($this->a, fn () => Department::query()->sole());
        $this->assertSame($branch->id, $department->branch_id);

        $this->actingAs($owner)->get($this->host($this->a, '/manage/organization'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/organization')->has('branches', 1)->where('branches.0.departments.0.name.en', 'Languages')->where('canCreate', true));

        // A manager chosen for the branch also gets the branch manager role there.
        $manager = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());
        $managerMembership = $this->membershipOf($this->a, $manager);
        $this->actingAs($owner)->put($this->host($this->a, '/manage/organization/branches/'.$branch->id), ['name' => ['en' => 'Maadi'], 'manager_membership_id' => $managerMembership->id])
            ->assertSessionHasNoErrors();
        $this->assertContains('branch_manager', $this->rolesIn($this->a, $manager));
        $this->assertSame($managerMembership->id, $this->inTenant($this->a, fn () => $branch->fresh()->manager_membership_id));

        // A branch with staff cannot be removed.
        $this->actingAs($owner)->delete($this->host($this->a, '/manage/organization/branches/'.$branch->id))->assertSessionHasErrors('branch');
    }

    public function test_a_branch_manager_edits_only_their_branch(): void
    {
        $mine = $this->branch($this->a, ['name' => ['en' => 'Mine']]);
        $other = $this->branch($this->a, ['name' => ['en' => 'Other']]);
        $manager = $this->member($this->a, 'branch_manager', User::factory()->withTwoFactor()->create(), $mine->id);

        $this->actingAs($manager)->get($this->host($this->a, '/manage/organization'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('branches', 1)->where('branches.0.id', $mine->id)->where('canCreate', false)->where('people', []));

        $this->actingAs($manager)->put($this->host($this->a, '/manage/organization/branches/'.$mine->id), ['name' => ['en' => 'Mine renamed']])->assertSessionHasNoErrors();
        $this->actingAs($manager)->put($this->host($this->a, '/manage/organization/branches/'.$other->id), ['name' => ['en' => 'Taken']])->assertForbidden();
        $this->actingAs($manager)->post($this->host($this->a, '/manage/organization/branches/'.$other->id.'/departments'), ['name' => ['en' => 'X']])->assertForbidden();
        $this->actingAs($manager)->post($this->host($this->a, '/manage/organization/branches/'.$mine->id.'/departments'), ['name' => ['en' => 'Science']])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post($this->host($this->a, '/manage/organization/branches'), ['name' => ['en' => 'New']])->assertForbidden();
        $this->actingAs($manager)->delete($this->host($this->a, '/manage/organization/branches/'.$mine->id))->assertForbidden();
        // Choosing a branch's manager is for academy-wide administrators.
        $this->actingAs($manager)->put($this->host($this->a, '/manage/organization/branches/'.$mine->id), ['name' => ['en' => 'Mine'], 'manager_membership_id' => null])->assertForbidden();

        $this->assertSame('Mine renamed', $this->inTenant($this->a, fn () => $mine->fresh()->name['en']));
        $this->assertSame('Other', $this->inTenant($this->a, fn () => $other->fresh()->name['en']));
    }

    public function test_individual_academies_have_no_organization_page(): void
    {
        $solo = $this->academy('solo', Tenant::TYPE_INDIVIDUAL);

        $this->actingAs($this->ownerOf($solo))->get($this->host($solo, '/manage/organization'))->assertNotFound();
    }

    public function test_teachers_and_students_cannot_open_it(): void
    {
        $teacher = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());
        $student = $this->member($this->a, 'student');

        $this->actingAs($teacher)->get($this->host($this->a, '/manage/organization'))->assertForbidden();
        $this->actingAs($student)->get($this->host($this->a, '/manage/organization'))->assertForbidden();
    }
}
