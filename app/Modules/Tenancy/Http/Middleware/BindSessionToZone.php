<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\DatabaseScope;
use App\Modules\Tenancy\SessionScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A web session is valid only on the host where the person signed in.
 *
 * Cookies are already host-only (SESSION_DOMAIN is empty), so a browser
 * never sends academy A's cookie to academy B. This middleware also covers
 * a copied cookie: the session remembers the academy it was created for,
 * and on any other host it is signed out. It then tells the database who
 * the signed-in person is (app.user_id), for the policies that need it.
 */
class BindSessionToZone
{
    public function __construct(
        private readonly DatabaseScope $scope,
        private readonly SessionScope $sessionScope,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');

        // Only users restored from the session cookie are checked; a user set
        // in code for this request alone (tests, internal calls) has no
        // session to be bound.
        if ($request->hasSession() && $request->session()->has($guard->getName()) && $guard->check()) {
            $bound = $request->session()->get(SessionScope::KEY);

            if ($bound !== $this->sessionScope->current()) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        $this->scope->bindUser($guard->id() === null ? null : (string) $guard->id());

        return $next($request);
    }
}
