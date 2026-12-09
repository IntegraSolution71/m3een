<?php

namespace App\Modules\Courses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\EnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A course's students: list with progress (students.view or
 * students.manage on the course), manual enrollment and revoking
 * (students.manage). Until payments arrive this is how priced courses
 * get their students.
 */
class CourseStudentController extends Controller
{
    public function __construct(private readonly CourseAccess $access) {}

    public function index(Request $request, Course $course): Response
    {
        $me = $this->access->membership($request->user()->id);
        $canManage = $this->access->can($me, 'students.manage', $course);
        abort_unless($canManage || $this->access->can($me, 'students.view', $course), 403);

        $enrollments = Enrollment::query()
            ->where('course_id', $course->id)
            ->with('student.user:id,name,email')
            ->orderByDesc('created_at')
            ->get();

        $certificates = Certificate::query()->where('course_id', $course->id)->get()->keyBy('enrollment_id');

        return Inertia::render('manage/courses/students', [
            'course' => $course->only(['id', 'title', 'price_minor', 'currency', 'certificate_enabled']),
            'canManage' => $canManage,
            'enrollments' => $enrollments->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'name' => $e->student->user->name,
                'email' => $e->student->user->email,
                'source' => $e->source,
                'status' => $e->status,
                'progress_percent' => $e->progress_percent,
                'starts_at' => $e->starts_at->toIso8601String(),
                'expires_at' => $e->expires_at?->toIso8601String(),
                'completed_at' => $e->completed_at?->toIso8601String(),
                'last_activity_at' => $e->last_activity_at?->toIso8601String(),
                'from_bundle' => $e->bundle_id !== null,
                'certificate' => ($c = $certificates->get($e->id)) === null ? null : [
                    'serial' => $c->serial,
                    'valid' => $c->isValid(),
                    'url' => $c->url(),
                ],
            ]),
        ]);
    }

    /**
     * Enrolls a person by the email of their M3een account. Someone who is
     * not yet in the academy joins it as a student.
     */
    public function store(Request $request, Course $course, EnrollmentService $enrollments, MembershipService $memberships): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->can($me, 'students.manage', $course), 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $user = User::query()->where('email', Str::lower($data['email']))->first();
        if ($user === null) {
            return back()->withErrors(['email' => __('No M3een account uses this email. Ask the student to sign up on the academy site first.')]);
        }

        DB::transaction(function () use ($user, $course, $data, $me, $enrollments, $memberships) {
            $student = Membership::query()->where('user_id', $user->id)->first() ?? $memberships->joinAsStudent($user);
            abort_if($student->status === Membership::STATUS_SUSPENDED, 422, __('This member is suspended.'));

            $enrollments->enroll(
                $course,
                $student,
                'manual',
                $me,
                isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null,
            );
        });

        return back()->with('status', 'student-enrolled');
    }

    public function revoke(Request $request, Course $course, Enrollment $enrollment, EnrollmentService $enrollments): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($enrollment->course_id === $course->id, 404);
        abort_unless($this->access->can($me, 'students.manage', $course), 403);

        $enrollments->revoke($enrollment);

        return back()->with('status', 'enrollment-revoked');
    }

    public function reinstate(Request $request, Course $course, Enrollment $enrollment, EnrollmentService $enrollments): RedirectResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($enrollment->course_id === $course->id, 404);
        abort_unless($this->access->can($me, 'students.manage', $course), 403);

        $enrollments->enroll($course, $enrollment->student, 'manual', $me);

        return back()->with('status', 'student-enrolled');
    }
}
