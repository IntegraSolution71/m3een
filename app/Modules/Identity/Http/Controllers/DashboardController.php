<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Tenancy\HostZone;
use App\Modules\Tenancy\Http\Controllers\AcademyController;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * /dashboard means something different in each zone.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, TenantContext $context): Response
    {
        return match (HostZone::current()) {
            HostZone::Central => app(AcademyController::class)->index($request)->toResponse($request),
            HostZone::Tenant => Inertia::render('dashboard', [
                'memberSince' => $context->membershipFor($request->user()->id)?->joined_at?->toDateString(),
            ])->toResponse($request),
            HostZone::Admin => Inertia::render('admin/dashboard', [
                'staffRole' => PlatformStaff::query()->find($request->user()->id)?->role,
                'permissions' => PlatformStaff::query()->find($request->user()->id)?->permissionKeys() ?? [],
            ])->toResponse($request),
        };
    }
}
