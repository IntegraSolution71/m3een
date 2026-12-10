<?php

namespace Tests\Feature\Isolation;

use App\Modules\Tenancy\SessionScope;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 5 (architecture doc): A's API token used on B's host is
 * rejected; A's session is not valid on B's host.
 */
class TokensAndSessionsTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_an_api_token_works_only_on_the_academy_it_was_issued_for(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $owner = $this->ownerOf($a);
        // The same person is also a member of B, so only the token's academy differs.
        $this->member($b, 'teacher', $owner);
        $token = $this->apiToken($a, $owner);

        $this->withToken($token)->getJson($this->host($a, '/api/v1/me'))
            ->assertOk()
            ->assertJsonPath('data.academy.id', $a->id);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson($this->host($b, '/api/v1/me'))->assertUnauthorized();
    }

    public function test_the_api_is_not_served_outside_an_academy_host(): void
    {
        $a = $this->academy('alpha');
        $token = $this->apiToken($a, $this->ownerOf($a));

        $this->withToken($token)->getJson($this->central('/api/v1/me'))->assertNotFound();
        $this->withToken($token)->getJson($this->admin('/api/v1/me'))->assertNotFound();
    }

    public function test_a_browser_session_is_not_accepted_by_the_api(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))
            ->getJson($this->host($a, '/api/v1/me'))
            ->assertUnauthorized();
    }

    public function test_a_session_created_on_one_academy_is_signed_out_on_another(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $user = $this->ownerOf($a);
        $this->member($b, 'owner', $user);

        // A session as it would exist after signing in on A, replayed on B.
        $session = [
            Auth::guard('web')->getName() => $user->id,
            SessionScope::KEY => $a->id,
        ];

        $this->withSession($session)->get($this->host($a, '/dashboard'))->assertOk();
        $this->assertAuthenticated();

        $this->app['auth']->forgetGuards();

        $this->withSession($session)->get($this->host($b, '/dashboard'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_signing_in_binds_the_session_to_that_academy(): void
    {
        $a = $this->academy('alpha');
        $user = $this->member($a, 'student');

        $this->post($this->host($a, '/login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
        $this->assertSame($a->id, session(SessionScope::KEY));
    }
}
