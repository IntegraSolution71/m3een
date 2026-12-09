<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The signed-in person must hold an active membership in the academy of
 * this host. Without one, web users see a "join this academy" page and API
 * clients get 403.
 */
class RequireMembership
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $membership = $this->context->membershipFor($request->user()?->getAuthIdentifier());

        if ($membership !== null && $membership->isActive()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('You are not a member of this academy.'));
        }

        return Inertia::render('academy/not-a-member', [
            'suspended' => $membership !== null,
        ])->toResponse($request)->setStatusCode(403);
    }
}
