<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\HostZone;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits a route to one or more zones: zone:tenant, zone:central,admin.
 * Anywhere else the route does not exist (404).
 */
class RequireZone
{
    public function handle(Request $request, Closure $next, string ...$zones): Response
    {
        abort_unless(in_array(HostZone::current()->value, $zones, true), 404);

        return $next($request);
    }
}
