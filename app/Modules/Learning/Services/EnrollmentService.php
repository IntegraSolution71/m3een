<?php

namespace App\Modules\Learning\Services;

use App\Modules\Billing\Services\Entitlements;
use App\Modules\Billing\Services\UsageMeter;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CoursePrerequisite;
use App\Modules\Identity\Models\Membership;
use App\Modules\Integrations\Services\WebhookPayloads;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Learning\Models\Enrollment;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Enrolling students. Three ways in: a student enrolls in a free course,
 * staff with students.manage enroll them by hand (any course, free or
 * priced), or a paid order (phase 5) enrolls them inside the transaction
 * that records the payment (Payments\Services\Fulfilment).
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
        // A paid order always enrolls (the money is in); anything else must
        // fit the plan's active-student limit.
        if ($source !== 'order' && ! app(UsageMeter::class)->isActiveStudent($student->id)) {
            app(Entitlements::class)->ensureRoom('max_active_students');
        }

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

        if (! $hadAccess) {
            app(Webhooks::class)->emit('enrollment.created', [
                'enrollment_id' => $enrollment->id,
                'course_id' => $course->id,
                'course_title' => $course->title,
                'source' => $source,
                'order_id' => $enrollment->order_id,
                'bundle_id' => $enrollment->bundle_id,
                'expires_at' => $enrollment->expires_at?->toIso8601String(),
                'student' => WebhookPayloads::member($student),
            ]);
        }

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
