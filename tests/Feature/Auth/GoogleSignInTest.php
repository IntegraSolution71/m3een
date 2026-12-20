<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** "Continue with Google" (phase 2 step 12), with Google's replies simulated. */
class GoogleSignInTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    /** @var array<string, mixed> */
    private array $profile = ['sub' => '1098765', 'email' => 'Mona@Example.com', 'email_verified' => true, 'name' => 'Mona Ali'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'client-id.apps.googleusercontent.com', 'services.google.client_secret' => 'google-secret']);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token', 'id_token' => 'x']),
            'openidconnect.googleapis.com/v1/userinfo' => fn () => Http::response($this->profile),
        ]);
        $this->a = $this->academy('alpha');
    }

    public function test_a_new_person_signs_up_on_app_with_google(): void
    {
        $this->viaGoogle()->assertRedirect('/dashboard');

        $user = User::query()->where('email', 'mona@example.com')->sole();
        $this->assertSame('1098765', $user->google_sub);
        $this->assertNotNull($user->email_verified_at);
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://oauth2.googleapis.com/token'
            && $r['code'] === 'google-code' && $r['redirect_uri'] === 'http://app.m3een.test/auth/google/callback'
            && strlen((string) $r['code_verifier']) === 64);
    }

    public function test_an_academy_sign_in_returns_to_the_same_academy_once_and_only_in_the_same_browser(): void
    {
        $user = User::factory()->create(['email' => 'mona@example.com']);
        $this->member($this->a, 'student', $user);

        $start = $this->get($this->host($this->a, '/auth/google/start'))->assertRedirect();
        $flow = (string) session('google.flow');
        $to = (string) $start->headers->get('Location');
        $this->assertStringStartsWith('http://app.m3een.test/auth/google?from=', $to);

        $back = $this->viaGoogle($to);
        $complete = (string) $back->headers->get('Location');
        $this->assertStringStartsWith('http://alpha.m3een.test/auth/google/complete?code=', $complete);
        $this->assertGuest();

        // Another browser (no flow secret) cannot use the code.
        $this->flushSession();
        $this->get($complete)->assertRedirect('/login?google_error=expired');
        $this->assertGuest();

        // The code was spent by that attempt: start again in the right browser.
        $start = $this->get($this->host($this->a, '/auth/google/start'));
        $flow = (string) session('google.flow');
        $complete = (string) $this->viaGoogle((string) $start->headers->get('Location'))->headers->get('Location');
        $this->withSession(['google.flow' => $flow])->get($complete)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame('1098765', $user->fresh()->google_sub);
    }

    public function test_a_new_person_from_an_academy_becomes_its_student(): void
    {
        $start = $this->get($this->host($this->a, '/auth/google/start'));
        $flow = (string) session('google.flow');
        $complete = (string) $this->viaGoogle((string) $start->headers->get('Location'))->headers->get('Location');
        $this->withSession(['google.flow' => $flow])->get($complete)->assertRedirect('/dashboard');

        $user = User::query()->where('email', 'mona@example.com')->sole();
        $this->assertNotNull($this->inTenant($this->a, fn () => Membership::query()->where('user_id', $user->id)->first()));
    }

    public function test_a_forged_return_note_is_refused(): void
    {
        $this->get($this->central('/auth/google?from=eyJ0IjoiYSJ9.deadbeef'))->assertForbidden();
    }

    public function test_an_unverified_google_email_is_refused(): void
    {
        $this->profile['email_verified'] = false;
        $this->viaGoogle()->assertRedirect('/login?google_error=unverified');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'mona@example.com']);
    }

    public function test_an_unverified_local_account_loses_its_password_when_google_claims_it(): void
    {
        $squatter = User::factory()->unverified()->create(['email' => 'mona@example.com', 'password' => 'squatter-pass']);

        $this->viaGoogle()->assertRedirect('/dashboard');

        $squatter->refresh();
        $this->assertSame('1098765', $squatter->google_sub);
        $this->assertNotNull($squatter->email_verified_at);
        $this->assertFalse(Hash::check('squatter-pass', $squatter->password));
    }

    public function test_two_factor_still_applies(): void
    {
        $user = User::factory()->create(['email' => 'mona@example.com']);
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

        $this->viaGoogle()->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->assertSame($user->id, session('login.id'));
    }

    public function test_the_button_shows_only_where_google_is_set_up(): void
    {
        $this->get($this->central('/login'))->assertInertia(fn ($p) => $p->where('googleUrl', '/auth/google'));
        $this->get($this->host($this->a, '/login'))->assertInertia(fn ($p) => $p->where('googleUrl', '/auth/google/start'));
        $this->get($this->host($this->a, '/login?google_error=<b>hi</b>'))->assertInertia(fn ($p) => $p->where('googleError', null));

        config(['services.google.client_id' => null]);
        $this->get($this->central('/login'))->assertInertia(fn ($p) => $p->where('googleUrl', null));
        $this->get($this->central('/auth/google'))->assertNotFound();
    }

    /** Runs app → Google → callback; returns the callback's response. */
    private function viaGoogle(?string $from = null): TestResponse
    {
        $to = $this->get($from ?? $this->central('/auth/google'))->assertRedirect();
        $location = (string) $to->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $saved = session('google.state');

        return $this->withSession(['google.state' => $saved])
            ->get($this->central('/auth/google/callback?'.http_build_query(['state' => $query['state'], 'code' => 'google-code'])));
    }
}
