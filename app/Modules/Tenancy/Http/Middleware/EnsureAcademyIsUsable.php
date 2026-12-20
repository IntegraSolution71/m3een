<?php

namespace App\Modules\Tenancy\Http\Middleware;

use App\Modules\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended or cancelled academy shows a notice page; a read-only academy
 * refuses changes. Neither state deletes anything.
 *
 * Signing in and the billing pages stay open in every state, so the owner
 * can always pay and bring the academy back (the billing controllers check
 * the person's permission themselves). So do M3een support tickets and
 * support access, so an academy in any state can reach M3een support.
 *
 * In a read-only academy students keep learning: they may still start and
 * submit exams, upload answers, mark lessons done and manage their own
 * notifications (STUDENT_WORK). Every staff change stays refused.
 */
class EnsureAcademyIsUsable
{
    public const array ALWAYS_OPEN = [
        'manage.billing.*', 'manage.support.*', 'manage.support-access.*', 'login', 'login.*', 'logout', 'academy.handoff', 'academy.google.*', 'two-factor.*',
        'password.confirm', 'password.confirm.*', 'password.confirmation', 'locale.update',
    ];

    /** Student actions still allowed while the academy is read-only. */
    public const array STUDENT_WORK = [
        'exams.start', 'attempts.save', 'attempts.submit', 'attempts.files.store',
        'learn.complete', 'learn.watched',
        'notifications.read-all', 'notifications.preferences', 'notifications.messaging',
    ];

    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->tenant();

        if ($tenant === null || $tenant->isUsable() || $request->routeIs(...self::ALWAYS_OPEN)) {
            return $next($request);
        }

        if ($tenant->status === 'read_only') {
            if ($request->isMethodSafe() || $request->routeIs('logout', ...self::STUDENT_WORK)) {
                return $next($request);
            }

            abort(423, __('This academy is read-only.'));
        }

        if ($request->expectsJson()) {
            abort(423, __('This academy is not available.'));
        }

        return Inertia::render('academy/unavailable', [
            'status' => $tenant->status,
            'canManageBilling' => $request->user() !== null && Gate::any(['subscription.view', 'subscription.manage']),
        ])
            ->toResponse($request)
            ->setStatusCode(423);
    }
}
