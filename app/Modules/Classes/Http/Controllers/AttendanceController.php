<?php

namespace App\Modules\Classes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Classes\Services\ClassAccess;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Taking attendance for one session: one mark per student of the class.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ClassAccess $access,
    ) {}

    public function edit(Request $request, ClassGroup $class, ClassSession $session): Response
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($session->class_group_id === $class->id, 404);
        abort_unless($this->access->canView($me, $class), 403);

        $records = AttendanceRecord::query()->where('class_session_id', $session->id)->get()->keyBy('student_membership_id');

        return Inertia::render('manage/classes/attendance', [
            'classGroup' => $class->only(['id', 'name']),
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'starts_at' => $session->starts_at->toIso8601String(),
                'ends_at' => $session->ends_at->toIso8601String(),
                'location' => $session->location,
                'status' => $session->status,
            ],
            'canManage' => $this->access->can($me, 'attendance.manage', $class),
            'students' => $class->members()->with('student.user:id,name')->get()->map(fn (ClassGroupMember $m) => [
                'membership_id' => $m->student_membership_id,
                'name' => $m->student->user->name,
                'status' => $records->get($m->student_membership_id)?->status,
                'note' => $records->get($m->student_membership_id)?->note,
            ])->sortBy('name')->values(),
            'statuses' => AttendanceRecord::STATUSES,
        ]);
    }

    public function update(Request $request, ClassGroup $class, ClassSession $session): RedirectResponse
    {
        $me = $this->context->membershipFor($request->user()->id);
        abort_unless($session->class_group_id === $class->id, 404);
        abort_unless($this->access->can($me, 'attendance.manage', $class), 403);
        abort_if($session->status === 'cancelled', 422, __('This session was cancelled.'));

        $members = $class->members()->pluck('student_membership_id')->all();
        $data = $request->validate([
            'marks' => ['required', 'array', 'max:500'],
            'marks.*.membership_id' => ['required', 'uuid', Rule::in($members)],
            'marks.*.status' => ['nullable', Rule::in(AttendanceRecord::STATUSES)],
            'marks.*.note' => ['nullable', 'string', 'max:300'],
        ]);

        DB::transaction(function () use ($data, $session, $me) {
            foreach ($data['marks'] as $mark) {
                if (($mark['status'] ?? null) === null) {
                    AttendanceRecord::query()->where('class_session_id', $session->id)->where('student_membership_id', $mark['membership_id'])->delete();

                    continue;
                }

                AttendanceRecord::query()->updateOrCreate(
                    ['class_session_id' => $session->id, 'student_membership_id' => $mark['membership_id']],
                    ['status' => $mark['status'], 'note' => $mark['note'] ?? null, 'marked_by' => $me?->id, 'source' => 'manual'],
                );
            }
        });

        return back()->with('status', 'attendance-saved');
    }
}
