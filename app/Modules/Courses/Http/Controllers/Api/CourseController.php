<?php

namespace App\Modules\Courses\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Courses and enrollments over the academy API (/api/v1). Same rules as
 * the dashboard: courses.edit to list and read courses, students.view or
 * students.manage on the course for its enrollments.
 */
class CourseController extends Controller
{
    public function __construct(private readonly CourseAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->canCreate($me), 403);

        $courses = $this->access->scopeManageable(Course::query(), $me)->orderBy('created_at')->get();

        return response()->json(['data' => $courses->map(fn (Course $c) => $this->present($c))->values()]);
    }

    public function show(Request $request, Course $course): JsonResponse
    {
        abort_unless($this->access->canEdit($this->access->membership($request->user()->id), $course), 403);

        return response()->json(['data' => $this->present($course)]);
    }

    public function enrollments(Request $request, Course $course): JsonResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->can($me, 'students.manage', $course) || $this->access->can($me, 'students.view', $course), 403);

        $rows = Enrollment::query()->where('course_id', $course->id)->orderBy('created_at')->get();

        return response()->json(['data' => $rows->map(fn (Enrollment $e) => $this->presentEnrollment($e))->values()]);
    }

    /** Enrolls an existing member of the academy by email (manual source). */
    public function enroll(Request $request, Course $course, EnrollmentService $enrollments): JsonResponse
    {
        $me = $this->access->membership($request->user()->id);
        abort_unless($this->access->can($me, 'students.manage', $course), 403);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ]);

        $userId = User::query()->where('email', Str::lower($data['email']))->value('id');
        $student = $userId === null ? null : Membership::query()->where('user_id', $userId)->first();
        abort_if($student === null, 422, 'No member of this academy has this email.');

        $enrollment = $enrollments->enroll($course, $student, 'manual', $me, isset($data['expires_at']) ? Carbon::parse($data['expires_at'])->endOfDay() : null);

        return response()->json(['data' => $this->presentEnrollment($enrollment)], 201);
    }

    /** @return array<string, mixed> */
    private function present(Course $course): array
    {
        return $course->only([
            'id', 'slug', 'title', 'subtitle', 'status', 'visibility', 'level', 'language',
            'price_minor', 'currency', 'sequential', 'access_days', 'category_id', 'subject_id', 'branch_id',
        ]) + ['published_at' => $course->published_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function presentEnrollment(Enrollment $e): array
    {
        return $e->only(['id', 'student_membership_id', 'course_id', 'source', 'status', 'progress_percent']) + [
            'starts_at' => $e->starts_at->toIso8601String(),
            'expires_at' => $e->expires_at?->toIso8601String(),
            'completed_at' => $e->completed_at?->toIso8601String(),
        ];
    }
}
