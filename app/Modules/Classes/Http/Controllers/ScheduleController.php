<?php

namespace App\Modules\Classes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Classes\Services\ClassAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "My schedule": the sessions a person teaches and the sessions of the
 * classes they study in, from today on, with their own attendance for
 * past sessions.
 */
class ScheduleController extends Controller
{
    public function __invoke(Request $request, ClassAccess $access, Authorizer $authorizer, TenantContext $context): Response
    {
        $me = $context->membershipFor($request->user()->id) ?? abort(403);
        $from = now()->startOfDay();
        $until = now()->addDays(28)->endOfDay();

        $teachingGroupIds = $authorizer->allows($me, 'attendance.manage')
            ? $access->scopeManageable(ClassGroup::query(), $me)->pluck('id')
            : collect();
        $studyGroupIds = ClassGroupMember::query()->where('student_membership_id', $me->id)->pluck('class_group_id');

        $map = fn (ClassSession $s) => [
            'id' => $s->id,
            'class_id' => $s->class_group_id,
            'class' => $s->classGroup->name,
            'title' => $s->title,
            'starts_at' => $s->starts_at->toIso8601String(),
            'ends_at' => $s->ends_at->toIso8601String(),
            'location' => $s->location,
            'status' => $s->status,
        ];

        $sessions = fn ($ids) => ClassSession::query()
            ->whereIn('class_group_id', $ids)
            ->whereBetween('starts_at', [$from, $until])
            ->with('classGroup:id,name')
            ->orderBy('starts_at')
            ->limit(300)
            ->get()
            ->filter(fn (ClassSession $s) => $s->classGroup !== null)
            ->map($map)
            ->values();

        return Inertia::render('schedule', [
            'teaching' => $sessions($teachingGroupIds),
            'studying' => $sessions($studyGroupIds),
            'attendance' => AttendanceRecord::query()
                ->where('student_membership_id', $me->id)
                ->with('session.classGroup:id,name')
                ->latest()
                ->limit(30)
                ->get()
                ->filter(fn (AttendanceRecord $r) => $r->session?->classGroup !== null)
                ->map(fn (AttendanceRecord $r) => [
                    'id' => $r->id,
                    'status' => $r->status,
                    'class' => $r->session->classGroup->name,
                    'starts_at' => $r->session->starts_at->toIso8601String(),
                ])->values(),
        ]);
    }
}
