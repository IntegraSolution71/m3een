<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Tenancy\HostZone;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Nobody signs up on admin.m3een.io; staff accounts are granted by command. */
class BlockAdminSignUp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (HostZone::current() === HostZone::Admin && $request->routeIs('register', 'register.store')) {
            abort(404);
        }

        return $next($request);
    }
}
