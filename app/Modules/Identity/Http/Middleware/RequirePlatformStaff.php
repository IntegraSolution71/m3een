<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Identity\Models\PlatformStaff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user() !== null && PlatformStaff::query()->whereKey($request->user()->getAuthIdentifier())->exists(),
            403,
        );

        return $next($request);
    }
}
