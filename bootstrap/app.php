<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Modules\Billing\Exceptions\BillingError;
use App\Modules\Billing\Exceptions\LimitReached;
use App\Modules\Identity\Http\Middleware\BindApiUser;
use App\Modules\Identity\Http\Middleware\BlockAdminSignUp;
use App\Modules\Identity\Http\Middleware\RequireMembership;
use App\Modules\Identity\Http\Middleware\RequireMfa;
use App\Modules\Identity\Http\Middleware\RequirePlatformStaff;
use App\Modules\Identity\Http\Middleware\RequireZoneAccess;
use App\Modules\Tenancy\Http\Middleware\BindSessionToZone;
use App\Modules\Tenancy\Http\Middleware\EnsureAcademyIsUsable;
use App\Modules\Tenancy\Http\Middleware\RequireZone;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Ai/Console',
        __DIR__.'/../app/Modules/Audit/Console',
        __DIR__.'/../app/Modules/Billing/Console',
        __DIR__.'/../app/Modules/Identity/Console',
        __DIR__.'/../app/Modules/Insights/Console',
        __DIR__.'/../app/Modules/Integrations/Console',
        __DIR__.'/../app/Modules/Learning/Console',
        __DIR__.'/../app/Modules/Live/Console',
        __DIR__.'/../app/Modules/Messaging/Console',
        __DIR__.'/../app/Modules/Payments/Console',
        __DIR__.'/../app/Modules/Tenancy/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // Tenant resolution comes first, so the whole request (session,
        // authentication, controllers) runs inside the academy's scope.
        $middleware->web(prepend: [ResolveTenant::class]);
        $middleware->api(prepend: [ResolveTenant::class]);

        $middleware->web(append: [
            BindSessionToZone::class,
            BlockAdminSignUp::class,
            EnsureAcademyIsUsable::class,
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);

        $middleware->api(append: [EnsureAcademyIsUsable::class]);

        $middleware->alias([
            'zone' => RequireZone::class,
            'member' => RequireMembership::class,
            'mfa' => RequireMfa::class,
            'staff' => RequirePlatformStaff::class,
            'zone.access' => RequireZoneAccess::class,
            'api.user' => BindApiUser::class,
        ]);

        $middleware->priority([
            ResolveTenant::class,
            StartSession::class,
            BindSessionToZone::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A record that is not found (or belongs to another academy) is a
        // plain 404. Laravel's default message names the model class and
        // echoes the id, which JSON clients would see even in production.
        $exceptions->map(ModelNotFoundException::class, fn (ModelNotFoundException $e) => new NotFoundHttpException('Not found.', $e));

        // A plan limit or a billing rule: a clear message, never a crash.
        $exceptions->render(function (LimitReached|BillingError $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'entitlement' => $e instanceof LimitReached ? $e->key : null,
                    'limit' => $e instanceof LimitReached ? $e->limit : null,
                ], $e instanceof LimitReached ? 403 : 422);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $e->getMessage()]);

            return back()->withErrors(['billing' => $e->getMessage()]);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
