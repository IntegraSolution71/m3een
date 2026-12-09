<?php

namespace App\Modules\People\Services;

use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Services\ClassAccess;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which students a staff member may see or manage.
 *
 * With students.view or students.manage everywhere ("all"), every
 * student of the academy. With a narrower grant (branch, own, assigned),
 * the students enrolled in courses they may manage with that permission,
 * or placed in classes they may manage.
 */
class StudentDirectory
{
    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly CourseAccess $courses,
        private readonly ClassAccess $classes,
    ) {}

    /**
     * Student memberships the member may see with $permission. Null when
     * they have no such permission at all.
     *
     * @return Builder<Membership>|null
     */
    public function visible(Membership $me, string $permission = 'students.view'): ?Builder
    {
        $permissions = $permission === 'students.view' ? ['students.view', 'students.manage'] : [$permission];
        $students = Membership::query()->whereHas('roleAssignments.role', fn ($q) => $q->where('key', 'student'));

        foreach ($permissions as $perm) {
            if ($this->authorizer->allowsEverywhere($me, $perm)) {
                return $students;
            }
        }

        // Students (self) and parents (children) hold students.view too,
        // but for their own record only; the directory is for staff.
        $staffScoped = array_values(array_filter(
            $permissions,
            fn (string $perm) => array_filter(
                $this->authorizer->grants($me),
                fn ($g) => $g->permission === $perm && in_array($g->scope, ['branch', 'own', 'assigned'], true),
            ) !== [],
        ));

        if ($staffScoped === []) {
            return null;
        }

        $courseIds = [];
        $classIds = [];
        foreach ($staffScoped as $perm) {
            $courseIds = [...$courseIds, ...$this->courses->scopeManageable(Course::query(), $me, $perm)->pluck('id')->all()];
        }
        if ($this->authorizer->allows($me, 'attendance.manage')) {
            $classIds = $this->classes->scopeManageable(ClassGroup::query(), $me)->pluck('id')->all();
        }

        return $students->where(function (Builder $q) use ($courseIds, $classIds) {
            $q->whereIn('id', fn ($sub) => $sub->select('student_membership_id')->from('enrollments')->whereIn('course_id', $courseIds ?: ['00000000-0000-0000-0000-000000000000']))
                ->orWhereIn('id', fn ($sub) => $sub->select('student_membership_id')->from('class_group_members')->whereIn('class_group_id', $classIds ?: ['00000000-0000-0000-0000-000000000000']));
        });
    }

    public function canSee(?Membership $me, Membership $student, string $permission = 'students.view'): bool
    {
        return $me !== null && ($this->visible($me, $permission)?->whereKey($student->id)->exists() ?? false);
    }

    public function canManage(?Membership $me, Membership $student): bool
    {
        return $this->canSee($me, $student, 'students.manage');
    }
}
