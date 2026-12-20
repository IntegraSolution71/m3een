<?php

namespace App\Modules\Assessments\Services;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Authorization\ResourceScope;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\Progression;

/**
 * Who may do what with exams.
 *
 * - Building banks and exams: assessments.manage on the course
 *   (all, branch, own or assigned, as for editing the course).
 * - Grading and releasing results: grading.manage on the course.
 * - Taking an exam: assessments.take, an enrollment that gives access
 *   now, and, for an exam behind a quiz lesson, that lesson open to them.
 * - Seeing results: the student (results.view self) and their verified
 *   parents (results.view children), once results are released.
 */
class AssessmentAccess
{
    public function __construct(
        private readonly CourseAccess $courses,
        private readonly Authorizer $authorizer,
        private readonly Progression $progression,
    ) {}

    public function canManage(?Membership $me, Course $course): bool
    {
        return $this->courses->can($me, 'assessments.manage', $course);
    }

    public function canGrade(?Membership $me, Course $course): bool
    {
        return $this->courses->can($me, 'grading.manage', $course);
    }

    /** Staff who may look at the exam's attempts (builders or graders). */
    public function isStaff(?Membership $me, Course $course): bool
    {
        return $this->canManage($me, $course) || $this->canGrade($me, $course);
    }

    public function enrollmentOf(?Membership $me, Course $course): ?Enrollment
    {
        return $this->courses->enrollmentOf($me, $course);
    }

    /**
     * Why the student may not start a new attempt now, or null when they may.
     * Reasons: closed, not_open_yet, enroll, access_ended, lesson_locked,
     * no_attempts_left, no_permission.
     */
    public function cannotStartBecause(?Membership $me, Assessment $assessment, ?Enrollment $enrollment, int $attemptsUsed, int $extraAttempts = 0): ?string
    {
        if ($me === null || ! $this->authorizer->allows($me, 'assessments.take')) {
            return 'no_permission';
        }

        if ($enrollment === null) {
            return 'enroll';
        }

        if (! $enrollment->grantsAccess()) {
            return 'access_ended';
        }

        if ($assessment->status !== 'published' || ($assessment->closes_at !== null && $assessment->closes_at->isPast())) {
            return 'closed';
        }

        if ($assessment->opens_at !== null && $assessment->opens_at->isFuture()) {
            return 'not_open_yet';
        }

        if ($assessment->lesson_id !== null && $assessment->lesson !== null
            && ! $this->progression->canOpen($assessment->course, $assessment->lesson, $enrollment)) {
            return 'lesson_locked';
        }

        if ($assessment->attempts_allowed !== null && $attemptsUsed >= $assessment->attempts_allowed + $extraAttempts) {
            return 'no_attempts_left';
        }

        return null;
    }

    /** May this person see this attempt's score and answers now? */
    public function canSeeResult(?Membership $me, Attempt $attempt): bool
    {
        if ($me === null) {
            return false;
        }

        $assessment = $attempt->assessment;
        if ($this->isStaff($me, $assessment->course)) {
            return true;
        }

        // Self for the student, children for a verified parent. Staff of
        // the academy see attempts through isStaff() above.
        return $attempt->status === Attempt::GRADED
            && $assessment->resultsReleased()
            && $this->authorizer->allows($me, 'results.view', new ResourceScope(subjectMembershipId: $attempt->student_membership_id));
    }
}
