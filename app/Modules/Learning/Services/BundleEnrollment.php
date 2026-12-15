<?php

namespace App\Modules\Learning\Services;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enrolling in a bundle enrolls the student in each of its courses, in
 * one transaction. Bundle access_days, when set, overrides each course's
 * own access period. Course prerequisites are not checked inside a
 * bundle: the bundle is the academy's chosen path. A bundle that renews
 * is a membership: each purchase adds one access period.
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

        // A membership renewal adds a period to the access the student
        // still has, so paying early loses nothing.
        $paidUntil = $bundle->renews ? $this->paidUntil($bundle, $student) : null;
        $from = $paidUntil !== null && $paidUntil->isFuture() ? $paidUntil : now();
        $expiresAt = $bundle->access_days !== null ? $from->addDays($bundle->access_days) : null;

        return DB::transaction(function () use ($bundle, $courses, $student, $source, $by, $expiresAt, $orderId) {
            $enrollments = array_values($courses->map(
                fn (Course $course) => $this->enrollments->enroll($course, $student, $source, $by, $expiresAt, $orderId, $bundle->id),
            )->all());

            if ($bundle->renews) {
                // Enrollments the membership already held keep their terms in
                // enroll(); move them all to the new end date.
                $this->held($bundle, $student)->update(['expires_at' => $expiresAt, 'renewal_reminded_at' => null]);
            }

            return $enrollments;
        });
    }

    /** When the student's membership (or bundle access) ends; null if they have none. */
    public function paidUntil(Bundle $bundle, Membership $student): ?CarbonImmutable
    {
        $until = $this->held($bundle, $student)->max('expires_at');

        return $until !== null ? CarbonImmutable::parse($until) : null;
    }

    /**
     * A membership can be paid for again from this many days before its end
     * (a week for a monthly one), so nobody pays months ahead by mistake.
     */
    public static function renewalWindowDays(Bundle $bundle): int
    {
        return min(7, max(1, intdiv((int) $bundle->access_days, 4)));
    }

    /** Whether the student may pay for the next period now. */
    public function canRenew(Bundle $bundle, Membership $student): bool
    {
        $until = $this->paidUntil($bundle, $student);

        return $until === null || $until->lessThanOrEqualTo(now()->addDays(self::renewalWindowDays($bundle)));
    }

    /**
     * A refund of a membership order takes back the period it paid for,
     * not the whole membership: earlier periods were paid separately.
     */
    public function shorten(Bundle $bundle, Membership $student): int
    {
        $until = $this->paidUntil($bundle, $student);
        if ($until === null || $bundle->access_days === null) {
            return 0;
        }

        return $this->held($bundle, $student)->update(['expires_at' => $until->subDays($bundle->access_days)]);
    }

    /** @return Builder<Enrollment> */
    private function held(Bundle $bundle, Membership $student): Builder
    {
        return Enrollment::query()
            ->where('bundle_id', $bundle->id)
            ->where('student_membership_id', $student->id)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED]);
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
