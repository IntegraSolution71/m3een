<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended or cancelled academy shows a notice page; a read-only academy
 * refuses changes. Neither state deletes anything.
 */
class EnsureAcademyIsUsable
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->tenant();

        if ($tenant === null || $tenant->isUsable()) {
            return $next($request);
        }

        if ($tenant->status === 'read_only') {
            if ($request->isMethodSafe() || $request->routeIs('logout')) {
                return $next($request);
            }

            abort(423, __('This academy is read-only.'));
        }

        if ($request->expectsJson()) {
            abort(423, __('This academy is not available.'));
        }

        return Inertia::render('academy/unavailable', ['status' => $tenant->status])
            ->toResponse($request)
            ->setStatusCode(423);
    }
}
