<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Models\User;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Services\GoogleSignIn;
use App\Modules\Identity\Services\GoogleSignInFailed;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureAccountLinks();
    }

    /**
     * Password reset links (phase 9, SEC-01). One login opens every academy,
     * so a reset link is a key to the whole account. A custom domain's DNS
     * belongs to the academy owner, who could point it at their own server
     * once verified and collect the tokens of anyone sent a link there. Links
     * asked for on a custom domain therefore use the academy's own
     * <slug>.<root> address; M3een's own hosts keep their host.
     */
    private function configureAccountLinks(): void
    {
        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            $path = route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false);
            $host = strtolower(request()->getHost());
            $root = strtolower((string) config('m3een.root_domain'));

            if ($host === $root || str_ends_with($host, '.'.$root)) {
                return request()->getSchemeAndHttpHost().$path;
            }

            $tenant = app(TenantContext::class)->tenant();
            $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';
            $safeHost = $tenant !== null
                ? $tenant->slug.'.'.$root
                : config('m3een.central_subdomain').'.'.$root;

            return $scheme.'://'.$safeHost.$path;
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'googleUrl' => self::googleUrl(),
            'googleError' => GoogleSignInFailed::messageFor($request->query('google_error')),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/forgot-password', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/verify-email', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/register', [
            'googleUrl' => self::googleUrl(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            // On an academy that teaches by school grade, sign-up asks for it.
            'grades' => app(TenantContext::class)->check() ? AcademySettings::grades() : [],
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /** Where "Continue with Google" starts on this host; none on admin.<root>. */
    private static function googleUrl(): ?string
    {
        return match (true) {
            ! GoogleSignIn::enabled() => null,
            HostZone::current() === HostZone::Central => '/auth/google',
            HostZone::current() === HostZone::Tenant => '/auth/google/start',
            default => null,
        };
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

    }
}
