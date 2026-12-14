<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Learning\Services\AcademyDashboard;
use App\Modules\Platform\Services\PlatformDirectory;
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
                ...app(AcademyDashboard::class)->for($context->membershipFor($request->user()->id), app()->getLocale()),
            ])->toResponse($request),
            HostZone::Admin => Inertia::render('admin/dashboard', [
                'staffRole' => PlatformStaff::query()->find($request->user()->id)?->role,
                'permissions' => PlatformStaff::query()->find($request->user()->id)?->permissionKeys() ?? [],
                'stats' => PlatformStaff::query()->whereKey($request->user()->id)->exists() ? $this->platformStats() : null,
            ])->toResponse($request),
        };
    }

    /** @return array<string, int> */
    private function platformStats(): array
    {
        $academies = collect(app(PlatformDirectory::class)->academies());

        return [
            'academies' => $academies->count(),
            'individual' => $academies->where('type', 'individual')->count(),
            'institutions' => $academies->where('type', 'institution')->count(),
            'openTickets' => (int) $academies->sum('open_tickets'),
            'supportAccess' => $academies->whereNotNull('support_access_until')->count(),
        ];
    }
}
