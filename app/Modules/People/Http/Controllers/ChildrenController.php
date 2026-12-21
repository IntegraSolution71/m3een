<?php

namespace App\Modules\People\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Models\WeeklySummary;
use App\Modules\Identity\Models\Membership;
use App\Modules\People\Services\Guardians;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A parent's view of their linked children: courses and progress,
 * attendance and certificates. Only verified links count.
 */
class ChildrenController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Guardians $guardians,
    ) {}

    public function index(Request $request): Response
    {
        $me = $this->context->membershipFor($request->user()->id) ?? abort(403);

        return Inertia::render('children/index', [
            'linked' => $this->guardians->childrenOf($me)->map(fn (Membership $child) => [
                'id' => $child->id,
                'name' => $child->user->name,
                'active_courses' => $child->enrollments()->where('status', 'active')->count(),
                'completed_courses' => $child->enrollments()->where('status', 'completed')->count(),
            ])->values(),
        ]);
    }

    public function show(Request $request, Membership $child): Response
    {
        $me = $this->context->membershipFor($request->user()->id) ?? abort(403);
        abort_unless($this->guardians->isParentOf($me, $child), 404);
        $child->load('user:id,name');

        return Inertia::render('children/show', [
            'child' => ['id' => $child->id, 'name' => $child->user->name],
            // The latest weekly AI summary (Phase 3), if the academy sends them.
            'weeklySummary' => WeeklySummary::query()->where('student_membership_id', $child->id)->latest('week_start')->first(['summary', 'week_start'])?->only(['summary', 'week_start']),
            ...StudentController::record($child, staff: false),
        ]);
    }
}
