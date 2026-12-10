<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use App\Modules\Identity\Models\Role;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDomain;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AcademyProvisioningTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_a_signed_in_person_can_create_an_individual_academy(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->post($this->central('/academies'), ['name' => 'أكاديمية النور', 'slug' => 'alnoor', 'type' => 'individual'])
            ->assertRedirect();

        // Straight into the new academy's branding setup, through a one-time sign-in link.
        $this->assertStringStartsWith('http://alnoor.m3een.test/auth/handoff?', $response->headers->get('Location'));
        $this->assertStringContainsString('next=%2Fmanage%2Fbranding', $response->headers->get('Location'));

        $tenant = $this->tenantBySlug('alnoor', $user);
        $this->assertSame('individual', $tenant->type);
        $this->assertSame('trial', $tenant->status);

        $roles = $this->inTenant($tenant, fn () => Role::query()->orderBy('key')->pluck('key')->all());
        $this->assertSame(['owner', 'parent', 'student', 'teaching_assistant'], $roles);

        $hosts = $this->inTenant($tenant, fn () => TenantDomain::query()->pluck('host')->all());
        $this->assertSame(['alnoor.m3een.test'], $hosts);

        $this->assertSame(['owner'], $this->rolesIn($tenant, $user));
    }

    public function test_an_institution_gets_all_nine_academy_roles(): void
    {
        $tenant = $this->academy('nile', Tenant::TYPE_INSTITUTION);

        $roles = $this->inTenant($tenant, fn () => Role::query()->pluck('key')->sort()->values()->all());

        $this->assertSame([
            'academy_admin', 'accountant', 'branch_manager', 'owner', 'parent',
            'student', 'support_staff', 'teacher', 'teaching_assistant',
        ], $roles);
    }

    public function test_reserved_badly_formed_and_taken_addresses_are_refused(): void
    {
        $this->academy('taken');
        $user = User::factory()->create();

        foreach (['admin', 'app', 'Bad_Slug', '-dash', 'ab', 'taken'] as $slug) {
            $this->actingAs($user)
                ->from($this->central('/dashboard'))
                ->post($this->central('/academies'), ['name' => 'X', 'slug' => $slug, 'type' => 'individual'])
                ->assertSessionHasErrors('slug');
        }
    }

    public function test_academies_can_only_be_created_on_the_central_site(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, '/academies'), ['name' => 'X', 'slug' => 'other', 'type' => 'individual'])
            ->assertNotFound();
    }

    public function test_my_academies_lists_only_the_persons_own_academies(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha', owner: $user);
        $this->academy('bravo');
        $c = $this->academy('charlie');
        $this->member($c, 'student', $user);

        $this->actingAs($user)
            ->get($this->central('/dashboard'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('academies/index')
                ->has('academies', 2)
                ->where('academies', fn ($rows) => collect($rows)->pluck('slug')->sort()->values()->all() === ['alpha', 'charlie']));

        $this->assertNotNull($a);
    }

    private function tenantBySlug(string $slug, User $member): Tenant
    {
        return $this->allMembershipsOf($member)->firstWhere('tenant.slug', $slug)->tenant;
    }
}
