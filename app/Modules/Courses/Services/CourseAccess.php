<?php

namespace App\Modules\Courses\Services;

use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may manage and who may study a course.
 *
 * Managing follows the roles matrix: courses.edit and courses.publish with
 * the grant's scope (all, branch, own, assigned). Studying needs an
 * enrollment that grants access now; staff who may edit a course can
 * always open its lessons to check them.
 */
class CourseAccess
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function membership(?string $userId): ?Membership
    {
        return $this->context->membershipFor($userId);
    }

    public function can(?Membership $membership, string $permission, Course $course): bool
    {
        return $membership !== null
            && $this->authorizer->allows($membership, $permission, $course->scopeFor($membership->id));
    }

    public function canEdit(?Membership $membership, Course $course): bool
    {
        return $this->can($membership, 'courses.edit', $course);
    }

    /** Publishing and prices need courses.publish on the course. */
    public function canPublish(?Membership $membership, Course $course): bool
    {
        return $this->can($membership, 'courses.publish', $course);
    }

    /** May the person create courses at all (any scope)? */
    public function canCreate(?Membership $membership): bool
    {
        return $membership !== null && $this->authorizer->allows($membership, 'courses.edit');
    }

    /**
     * Narrows a course query to the courses a member may manage with a
     * permission, following each of their grants' scopes.
     *
     * @param  Builder<Course>  $query
     * @return Builder<Course>
     */
    public function scopeManageable(Builder $query, Membership $membership, string $permission = 'courses.edit'): Builder
    {
        $grants = array_filter($this->authorizer->grants($membership), fn ($g) => $g->permission === $permission);

        if ($grants === []) {
            return $query->whereRaw('false');
        }

        foreach ($grants as $grant) {
            if ($grant->scope === 'all') {
                return $query;
            }
        }

        return $query->where(function (Builder $q) use ($grants, $membership) {
            foreach ($grants as $grant) {
                match ($grant->scope) {
                    'branch' => $grant->departmentId !== null
                        ? $q->orWhere('department_id', $grant->departmentId)
                        : $q->orWhere('branch_id', $grant->branchId),
                    'own' => $q->orWhere('owner_membership_id', $membership->id)
                        ->orWhereHas('instructors', fn ($i) => $i->where('membership_id', $membership->id)->where('role', 'lead')),
                    'assigned' => $q->orWhereHas('instructors', fn ($i) => $i->where('membership_id', $membership->id)),
                    default => null,
                };
            }
        });
    }

    /** The student's enrollment in the course, whatever its state. */
    public function enrollmentOf(?Membership $membership, Course $course): ?Enrollment
    {
        if ($membership === null) {
            return null;
        }

        return Enrollment::query()
            ->where('course_id', $course->id)
            ->where('student_membership_id', $membership->id)
            ->first();
    }
}
