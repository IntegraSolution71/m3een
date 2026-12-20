<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Services\GoogleSignIn;
use App\Modules\Identity\Services\GoogleSignInFailed;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Continue with Google".
 *
 * On an academy host: start (keeps a flow secret in this host's session and
 * sends a signed note to app.<root>) → app.<root>/auth/google → Google →
 * app.<root>/auth/google/callback → back to the same academy host with a
 * one-time code (two minutes) → complete (checks the academy and the flow
 * secret, then signs in). On app.<root> the callback signs in directly.
 *
 * People with two-factor authentication still get the code challenge.
 */
class GoogleSignInController extends Controller
{
    public function __construct(private readonly GoogleSignIn $google) {}

    /** Academy host: begins the flow. */
    public function start(Request $request, TenantContext $context): RedirectResponse
    {
        abort_unless(GoogleSignIn::enabled(), 404);
        $flow = Str::random(40);
        $request->session()->put('google.flow', $flow);

        return redirect()->away(GoogleSignIn::centralUrl('/auth/google?'.http_build_query([
            'from' => GoogleSignIn::sealReturn((string) $context->id(), $request->getHost(), $flow),
        ])));
    }

    /** app.<root>: off to Google. */
    public function redirect(Request $request): RedirectResponse
    {
        abort_unless(GoogleSignIn::enabled(), 404);
        $from = null;
        if ($request->filled('from')) {
            $from = GoogleSignIn::openReturn((string) $request->query('from')) ?? abort(403);
        }

        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('google.state', ['state' => $state, 'verifier' => $verifier, 'from' => $from]);

        return redirect()->away($this->google->authorizeUrl($state, $verifier, Str::random(32)));
    }

    /** app.<root>: Google sends the person back here. */
    public function callback(Request $request): RedirectResponse
    {
        abort_unless(GoogleSignIn::enabled(), 404);
        $saved = $request->session()->pull('google.state');
        if (! is_array($saved) || ! hash_equals((string) ($saved['state'] ?? ''), (string) $request->query('state'))) {
            return $this->failed('expired');
        }
        $from = $saved['from'] ?? null;
        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            // The person cancelled on Google's page, or Google refused.
            return $this->failed('cancelled', $from);
        }

        try {
            [$user, $created] = $this->google->userFor($this->google->profile($code, (string) $saved['verifier']));
        } catch (GoogleSignInFailed $e) {
            return $this->failed($e->reason, $from);
        }

        if (is_array($from)) {
            $once = Str::random(48);
            Cache::put('m3een:google:'.hash('sha256', $once), [
                'user' => $user->id, 'tenant' => $from['t'], 'flow' => $from['f'], 'created' => $created,
            ], 120);

            return redirect()->away($this->hostUrl($from['h'], '/auth/google/complete?'.http_build_query(['code' => $once])));
        }

        return $this->signIn($request, $user);
    }

    /** Academy host: the person arrives back from app.<root>. */
    public function complete(Request $request, TenantContext $context, MembershipService $memberships): RedirectResponse
    {
        abort_unless(GoogleSignIn::enabled(), 404);
        $data = Cache::pull('m3een:google:'.hash('sha256', (string) $request->query('code')));
        $flow = (string) $request->session()->pull('google.flow', '');

        if (! is_array($data) || $data['tenant'] !== $context->id() || $flow === '' || ! hash_equals($data['flow'], hash('sha256', $flow))) {
            return $this->failed('expired');
        }

        $user = User::query()->whereKey((string) $data['user'])->firstOrFail();

        // New to M3een through this academy: a student here, as with the sign-up form.
        // Academies that ask for a grade let the person join from the next page.
        if ($data['created'] && AcademySettings::grades() === [] && $context->membershipFor($user->id) === null) {
            $memberships->joinAsStudent($user);
        }

        return $this->signIn($request, $user);
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        if ($user->two_factor_secret !== null && $user->two_factor_confirmed_at !== null) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** @param array{t: string, h: string, f: string}|null $from */
    private function failed(string $reason, ?array $from = null): RedirectResponse
    {
        $path = '/login?'.http_build_query(['google_error' => $reason]);

        return is_array($from) ? redirect()->away($this->hostUrl($from['h'], $path)) : redirect()->to($path);
    }

    private function hostUrl(string $host, string $path): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$host.$path;
    }
}
