<?php

namespace App\Modules\Identity\Services;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Continue with Google" with one M3een-owned OAuth client (OpenID Connect,
 * authorization code with PKCE). Google only ever talks to app.<root>;
 * academy hosts get the signed-in person through a one-time code.
 *
 * Endpoints are from Google's discovery document
 * (accounts.google.com/.well-known/openid-configuration).
 */
final class GoogleSignIn
{
    public const string AUTHORIZE_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const string TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const string USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** An address on app.<root domain>, where Google sends people back. */
    public static function centralUrl(string $path): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.config('m3een.central_subdomain').'.'.config('m3een.root_domain').$path;
    }

    public static function callbackUrl(): string
    {
        return self::centralUrl('/auth/google/callback');
    }

    public function authorizeUrl(string $state, string $verifier, string $nonce): string
    {
        return self::AUTHORIZE_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => self::callbackUrl(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Swaps the code for the person's Google profile. Only a verified
     * Google e-mail address is accepted.
     *
     * @return array{sub: string, email: string, name: string}
     */
    public function profile(string $code, string $verifier): array
    {
        try {
            $token = Http::asForm()->acceptJson()->timeout(15)->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => self::callbackUrl(),
                'grant_type' => 'authorization_code',
                'code_verifier' => $verifier,
            ]);
            $access = $token->json('access_token');
            if ($token->failed() || ! is_string($access) || $access === '') {
                throw new GoogleSignInFailed('failed');
            }

            $info = Http::withToken($access)->acceptJson()->timeout(15)->get(self::USERINFO_URL);
        } catch (ConnectionException) {
            throw new GoogleSignInFailed('unreachable');
        }

        $sub = $info->json('sub');
        $email = $info->json('email');
        if ($info->failed() || ! is_string($sub) || $sub === '' || ! is_string($email) || $email === '') {
            throw new GoogleSignInFailed('failed');
        }
        if ($info->json('email_verified') !== true) {
            throw new GoogleSignInFailed('unverified');
        }

        $name = $info->json('name');

        return ['sub' => $sub, 'email' => mb_strtolower($email), 'name' => is_string($name) && $name !== '' ? mb_substr($name, 0, 255) : Str::before($email, '@')];
    }

    /**
     * The M3een account for a Google profile: the one already linked, or
     * the one with the same e-mail (then linked), or a new one.
     *
     * An existing account whose e-mail was never verified may have been
     * opened by someone else with this address, so its password is
     * replaced and its sessions end before it is linked.
     *
     * @param  array{sub: string, email: string, name: string}  $profile
     * @return array{0: User, 1: bool} the account, and whether it is new
     */
    public function userFor(array $profile): array
    {
        $linked = User::query()->where('google_sub', $profile['sub'])->first();
        if ($linked !== null) {
            return [$linked, false];
        }

        $user = User::query()->whereRaw('lower(email) = ?', [$profile['email']])->first();
        if ($user !== null) {
            if ($user->google_sub !== null) {
                throw new GoogleSignInFailed('linked');
            }

            if ($user->email_verified_at === null) {
                $user->forceFill(['password' => Str::password(40), 'email_verified_at' => now()]);
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $user->forceFill(['google_sub' => $profile['sub']])->save();

            return [$user, false];
        }

        $user = User::create([
            'name' => $profile['name'],
            'email' => $profile['email'],
            'password' => Str::password(40),
            'locale' => app()->getLocale(),
        ]);
        $user->forceFill(['google_sub' => $profile['sub'], 'email_verified_at' => now()])->save();

        return [$user, true];
    }

    /**
     * A signed note from an academy host to app.<root>: which academy and
     * host to return to, and a hash of the flow secret kept in that host's
     * session. Only M3een can make one, and only for a host it serves.
     */
    public static function sealReturn(string $tenantId, string $host, string $flow): string
    {
        $payload = rtrim(strtr(base64_encode((string) json_encode([
            't' => $tenantId, 'h' => $host, 'f' => hash('sha256', $flow), 'x' => now()->addMinutes(10)->getTimestamp(),
        ])), '+/', '-_'), '=');

        return $payload.'.'.hash_hmac('sha256', $payload, self::key());
    }

    /** @return array{t: string, h: string, f: string}|null */
    public static function openReturn(string $sealed): ?array
    {
        [$payload, $signature] = array_pad(explode('.', $sealed, 2), 2, '');
        if ($payload === '' || ! hash_equals(hash_hmac('sha256', $payload, self::key()), $signature)) {
            return null;
        }

        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);
        if (! is_array($data) || ! is_string($data['t'] ?? null) || ! is_string($data['h'] ?? null)
            || ! is_string($data['f'] ?? null) || ! is_int($data['x'] ?? null) || $data['x'] < now()->getTimestamp()) {
            return null;
        }

        return ['t' => $data['t'], 'h' => $data['h'], 'f' => $data['f']];
    }

    private static function key(): string
    {
        return 'm3een-google-return|'.config('app.key');
    }
}
