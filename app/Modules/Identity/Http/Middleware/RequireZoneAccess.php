<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Tenancy\HostZone;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes shared by every zone: on an academy's host the person must be
 * a member, on the admin host a Bedaya staff member.
 */
class RequireZoneAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        return match (HostZone::current()) {
            HostZone::Tenant => app(RequireMembership::class)->handle($request, $next),
            HostZone::Admin => app(RequirePlatformStaff::class)->handle($request, $next),
            HostZone::Central => $next($request),
        };
    }
}
