<?php

namespace App\Modules\Learning\Services;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enrolling in a bundle enrolls the student in each of its courses, in
 * one transaction. Bundle access_days, when set, overrides each course's
 * own access period. Course prerequisites are not checked inside a
 * bundle: the bundle is the academy's chosen path.
 */
class BundleEnrollment
{
    public function __construct(private readonly EnrollmentService $enrollments) {}

    /** A student takes a free, published bundle themself. */
    public function selfEnroll(Bundle $bundle, Membership $student): void
    {
        if ($bundle->status !== 'published') {
            throw ValidationException::withMessages(['bundle' => __('This bundle is not open for enrollment.')]);
        }

        if (! $bundle->isFree()) {
            throw ValidationException::withMessages(['bundle' => __('This bundle is not free. Please contact the academy to enroll.')]);
        }

        $revoked = Enrollment::query()
            ->where('bundle_id', $bundle->id)
            ->where('student_membership_id', $student->id)
            ->where('status', Enrollment::STATUS_REVOKED)
            ->exists();

        if ($revoked) {
            throw ValidationException::withMessages(['bundle' => __('Your access to this bundle was ended by the academy. Please contact them.')]);
        }

        $this->enroll($bundle, $student, 'free');
    }

    /** @return list<Enrollment> */
    public function enroll(Bundle $bundle, Membership $student, string $source, ?Membership $by = null, ?string $orderId = null): array
    {
        $courses = $bundle->courses()->get();

        if ($courses->isEmpty()) {
            throw ValidationException::withMessages(['bundle' => __('This bundle has no courses yet.')]);
        }

        $expiresAt = $bundle->access_days !== null ? now()->addDays($bundle->access_days) : null;

        return DB::transaction(fn () => array_values($courses->map(
            fn (Course $course) => $this->enrollments->enroll($course, $student, $source, $by, $expiresAt, $orderId, $bundle->id),
        )->all()));
    }

    /** Ends the access this bundle gave; courses taken on their own stay. */
    public function revoke(Bundle $bundle, Membership $student): int
    {
        return Enrollment::query()
            ->where('bundle_id', $bundle->id)
            ->where('student_membership_id', $student->id)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
            ->get()
            ->each(fn (Enrollment $e) => $this->enrollments->revoke($e))
            ->count();
    }
}
