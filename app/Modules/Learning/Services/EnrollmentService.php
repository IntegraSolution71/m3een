<?php

namespace App\Modules\Learning\Services;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CoursePrerequisite;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Enrolling students. Until payments arrive (phase 5) there are two ways
 * in: a student enrolls in a free course, or staff with students.manage
 * enroll them by hand (any course, free or priced). A paid order will be
 * the third source and calls enroll() inside the payment transaction.
 */
class EnrollmentService
{
    /**
     * A student enrolls themself. Only in a free, published course that is
     * open to visitors, once its prerequisites are completed. A student
     * whose access staff revoked cannot enroll again on their own.
     */
    public function selfEnroll(Course $course, Membership $student): Enrollment
    {
        if (! $course->isOpenToVisitors()) {
            throw ValidationException::withMessages(['course' => __('This course is not open for enrollment.')]);
        }

        if (! $course->isFree()) {
            throw ValidationException::withMessages(['course' => __('This course is not free. Please contact the academy to enroll.')]);
        }

        $existing = $this->find($course, $student);

        if ($existing?->status === Enrollment::STATUS_REVOKED) {
            throw ValidationException::withMessages(['course' => __('Your access to this course was ended by the academy. Please contact them.')]);
        }

        if ($existing?->grantsAccess()) {
            return $existing;
        }

        $missing = $this->missingPrerequisites($course, $student);
        if ($missing !== []) {
            throw ValidationException::withMessages(['course' => __('Complete these courses first: :courses', ['courses' => implode('، ', $missing)])]);
        }

        return $this->enroll($course, $student, 'free');
    }

    /**
     * Creates or reactivates the enrollment. Staff may enroll a student
     * whatever the course's price or prerequisites.
     */
    public function enroll(Course $course, Membership $student, string $source, ?Membership $by = null, ?CarbonInterface $expiresAt = null, ?string $orderId = null, ?string $bundleId = null): Enrollment
    {
        $enrollment = $this->find($course, $student) ?? new Enrollment([
            'course_id' => $course->id,
            'student_membership_id' => $student->id,
        ]);

        $startsAt = now();
        $expiresAt ??= $course->access_days !== null ? $startsAt->copy()->addDays($course->access_days) : null;

        $wasCompleted = $enrollment->exists && $enrollment->completed_at !== null;
        $hadAccess = $enrollment->exists && $enrollment->grantsAccess();

        // A bundle claims only enrollments it opens: a course the student
        // already studies keeps its own terms and stays when the bundle
        // ends. Enrolling in the course directly detaches it from a bundle.
        if ($bundleId !== null && $hadAccess) {
            return $enrollment;
        }
        $enrollment->bundle_id = $bundleId;

        $enrollment->fill([
            'source' => $source,
            'order_id' => $orderId ?? $enrollment->order_id,
            'enrolled_by' => $by?->id,
            'status' => $wasCompleted ? Enrollment::STATUS_COMPLETED : Enrollment::STATUS_ACTIVE,
            'starts_at' => $hadAccess ? $enrollment->starts_at : $startsAt,
            'expires_at' => $expiresAt,
        ])->save();

        return $enrollment;
    }

    public function revoke(Enrollment $enrollment): Enrollment
    {
        $enrollment->update(['status' => Enrollment::STATUS_REVOKED]);

        return $enrollment;
    }

    /** @return list<string> titles of required courses the student has not completed */
    public function missingPrerequisites(Course $course, Membership $student): array
    {
        $required = CoursePrerequisite::query()->where('course_id', $course->id)->pluck('required_course_id');

        if ($required->isEmpty()) {
            return [];
        }

        $completed = Enrollment::query()
            ->where('student_membership_id', $student->id)
            ->whereIn('course_id', $required)
            ->whereNotNull('completed_at')
            ->pluck('course_id');

        return array_values(Course::query()
            ->whereIn('id', $required->diff($completed))
            ->orderBy('title')
            ->pluck('title')
            ->map(fn ($t): string => (string) $t)
            ->all());
    }

    private function find(Course $course, Membership $student): ?Enrollment
    {
        return Enrollment::query()
            ->where('course_id', $course->id)
            ->where('student_membership_id', $student->id)
            ->first();
    }
}
