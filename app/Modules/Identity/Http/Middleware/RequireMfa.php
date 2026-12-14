<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor authentication is required for academy owners (on their
 * academy) and for Bedaya staff (on the admin host), unless switched off in
 * config/m3een.php ("mfa"). Until it is turned on they are sent to the
 * security settings page and can do nothing else.
 */
class RequireMfa
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->hasEnabledTwoFactorAuthentication() || ! $this->mfaRequired($user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('Two-factor authentication is required for your role.'));
        }

        return redirect()->route('security.edit')->with('status', 'mfa-required');
    }

    private function mfaRequired(User $user): bool
    {
        return match (HostZone::current()) {
            HostZone::Tenant => config('m3een.mfa.owners')
                && (bool) $this->context->membershipFor($user->id)?->hasRole('owner'),
            HostZone::Admin => config('m3een.mfa.staff')
                && (bool) PlatformStaff::query()->find($user->id)?->mfa_enforced,
            HostZone::Central => false,
        };
    }
}
