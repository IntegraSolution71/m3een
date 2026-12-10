<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AcademyMembershipTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_signing_up_on_an_academy_site_makes_you_a_student_there_only(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->post($this->host($a, '/register'), [
            'name' => 'طالب جديد',
            'email' => 'student@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $user = User::query()->where('email', 'student@example.com')->firstOrFail();
        $this->assertSame(['student'], $this->rolesIn($a, $user));
        $this->assertSame(1, $this->allMembershipsOf($user)->count());
        $this->assertNull($this->inTenant($b, fn () => $b->memberships()->where('user_id', $user->id)->first()));
    }

    public function test_signing_up_on_the_central_site_joins_no_academy(): void
    {
        $this->post($this->central('/register'), [
            'name' => 'Teacher',
            'email' => 'teacher@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $user = User::query()->where('email', 'teacher@example.com')->firstOrFail();
        $this->assertSame(0, $this->allMembershipsOf($user)->count());
    }

    public function test_one_account_signs_in_on_every_academy_it_belongs_to(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $this->member($a, 'teacher', $user);
        $this->member($b, 'student', $user);

        foreach ([$a, $b] as $academy) {
            $this->post($this->host($academy, '/login'), ['email' => $user->email, 'password' => 'password']);
            $this->assertAuthenticatedAs($user);
            $this->post($this->host($academy, '/logout'));
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_a_signed_in_non_member_is_offered_to_join_and_can_join_as_a_student(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha');

        $this->actingAs($user)
            ->get($this->host($a, '/dashboard'))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('academy/not-a-member'));

        $this->actingAs($user)->post($this->host($a, '/join'))->assertRedirect(route('dashboard'));

        $this->assertSame(['student'], $this->rolesIn($a, $user));
        $this->actingAs($user)->get($this->host($a, '/dashboard'))->assertOk();
    }

    public function test_a_suspended_member_cannot_use_the_academy(): void
    {
        $a = $this->academy('alpha');
        $user = $this->member($a, 'teacher');
        $this->inTenant($a, fn () => $this->membershipOf($a, $user)->update(['status' => 'suspended']));

        $this->actingAs($user)
            ->get($this->host($a, '/dashboard'))
            ->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('suspended', true));
    }

    public function test_a_suspended_academy_shows_a_notice_and_keeps_its_data(): void
    {
        $a = $this->academy('alpha');
        $this->inTenant($a, fn () => $a->update(['status' => 'suspended']));

        $this->get($this->host($a, '/'))
            ->assertStatus(423)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('academy/unavailable'));

        $this->assertSame(1, $this->inTenant($a, fn () => $a->memberships()->count()));
    }

    public function test_a_read_only_academy_refuses_changes(): void
    {
        $a = $this->academy('alpha');
        $this->inTenant($a, fn () => $a->update(['status' => 'read_only']));
        $token = $this->apiToken($a, $this->ownerOf($a));

        $this->withToken($token)->getJson($this->host($a, '/api/v1/branches'))->assertOk();
        $this->withToken($token)->postJson($this->host($a, '/api/v1/branches'), ['name' => ['en' => 'X']])->assertStatus(423);
    }
}
