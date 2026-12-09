<?php

namespace Tests\Feature\Tenancy;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * One M3een login across academies: from app.m3een.io a member opens an
 * academy with a one-time link, without typing the password again.
 */
class AcademyHandoffTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_a_member_opens_an_academy_from_the_central_site_and_is_signed_in_there(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha');
        $this->member($a, 'teacher', $user);

        $location = $this->actingAs($user)
            ->post($this->central("/academies/{$a->id}/open"), [], ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->headers->get('X-Inertia-Location');

        $this->assertStringStartsWith('http://alpha.m3een.test/auth/handoff?', $location);

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->get($location)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        // The link works once.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($location)->assertForbidden();
    }

    public function test_a_link_for_one_academy_does_not_work_on_another(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $this->member($a, 'teacher', $user);
        $this->member($b, 'teacher', $user);

        $path = $this->handoffPath($a->id, $user->id);

        $this->get($this->host($b, $path))->assertForbidden();
        $this->assertGuest();
    }

    public function test_an_expired_or_tampered_link_is_refused(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha');
        $this->member($a, 'teacher', $user);
        $other = $this->member($a, 'owner');

        $expired = $this->handoffPath($a->id, $user->id, now()->subSecond());
        $this->get($this->host($a, $expired))->assertForbidden();

        $tampered = str_replace($user->id, $other->id, $this->handoffPath($a->id, $user->id));
        $this->get($this->host($a, $tampered))->assertForbidden();

        $this->assertGuest();
    }

    public function test_a_person_cannot_open_an_academy_they_do_not_belong_to(): void
    {
        $user = User::factory()->create();
        $a = $this->academy('alpha');

        $this->actingAs($user)->post($this->central("/academies/{$a->id}/open"))->assertNotFound();

        // Even with a valid link, a non-member is refused.
        $this->get($this->host($a, $this->handoffPath($a->id, $user->id)))->assertForbidden();
    }

    private function handoffPath(string $tenantId, string $userId, $expires = null): string
    {
        return URL::temporarySignedRoute('academy.handoff', $expires ?? now()->addMinute(), [
            'tenant' => $tenantId,
            'user' => $userId,
            'nonce' => Str::random(40),
        ], absolute: false);
    }
}
