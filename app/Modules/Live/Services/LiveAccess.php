<?php

namespace App\Modules\Live\Services;

use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Live\Models\LiveSession;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may run, see and join live sessions.
 *
 * - Scheduling and running: live.manage on the session's class or course
 *   (all, branch, own or assigned), or being its host.
 * - Seeing every session read-only: live.view academy-wide (support).
 * - Joining: live.join and being invited: a student of the class, or a
 *   student with access to the course now.
 */
class LiveAccess
{
    public function __construct(private readonly Authorizer $authorizer) {}

    public function canManage(?Membership $me, LiveSession $session): bool
    {
        return $me !== null && $this->authorizer->allows($me, 'live.manage', $session->scopeFor($me->id));
    }

    public function canView(?Membership $me, LiveSession $session): bool
    {
        return $this->canManage($me, $session) || $this->authorizer->allowsEverywhere($me, 'live.view');
    }

    public function canScheduleFor(?Membership $me, ?Course $course, ?ClassGroup $class): bool
    {
        if ($me === null) {
            return false;
        }

        $scope = $class?->scopeFor() ?? $course?->scopeFor($me->id);

        return $scope !== null && $this->authorizer->allows($me, 'live.manage', $scope);
    }

    public function isInvited(?Membership $me, LiveSession $session): bool
    {
        if ($me === null || ! $this->authorizer->allows($me, 'live.join')) {
            return false;
        }

        if ($session->class_group_id !== null) {
            return ClassGroupMember::query()
                ->where('class_group_id', $session->class_group_id)
                ->where('student_membership_id', $me->id)
                ->exists();
        }

        $enrollment = Enrollment::query()
            ->where('course_id', $session->course_id)
            ->where('student_membership_id', $me->id)
            ->first();

        return $enrollment?->grantsAccess() ?? false;
    }

    /**
     * Sessions a member is invited to: their classes' and their courses'.
     *
     * @param  Builder<LiveSession>  $query
     * @return Builder<LiveSession>
     */
    public function scopeInvited(Builder $query, Membership $me): Builder
    {
        $courseIds = Enrollment::query()
            ->where('student_membership_id', $me->id)
            ->get()
            ->filter(fn (Enrollment $e) => $e->grantsAccess())
            ->pluck('course_id')
            ->all();

        return $query->where(fn (Builder $q) => $q
            ->whereIn('class_group_id', ClassGroupMember::query()->where('student_membership_id', $me->id)->select('class_group_id'))
            ->orWhere(fn (Builder $c) => $c->whereNull('class_group_id')->whereIn('course_id', $courseIds)));
    }

    /**
     * Sessions a member may manage, following each of their live.manage grants.
     *
     * @param  Builder<LiveSession>  $query
     * @return Builder<LiveSession>
     */
    public function scopeManageable(Builder $query, Membership $me): Builder
    {
        $grants = array_filter($this->authorizer->grants($me), fn ($g) => $g->permission === 'live.manage');

        if ($grants === []) {
            return $query->whereRaw('false');
        }

        foreach ($grants as $grant) {
            if ($grant->scope === 'all') {
                return $query;
            }
        }

        $classes = ClassGroup::query()->select('id');
        $courses = Course::query()->select('id');

        return $query->where(function (Builder $q) use ($grants, $me, $classes, $courses) {
            $q->where('host_membership_id', $me->id);

            foreach ($grants as $grant) {
                if ($grant->scope === 'branch') {
                    $q->orWhereIn('class_group_id', (clone $classes)->where('branch_id', $grant->branchId))
                        ->orWhereIn('course_id', $grant->departmentId !== null
                            ? (clone $courses)->where('department_id', $grant->departmentId)
                            : (clone $courses)->where('branch_id', $grant->branchId));
                } elseif ($grant->scope === 'own' || $grant->scope === 'assigned') {
                    $q->orWhereIn('class_group_id', (clone $classes)->where('teacher_membership_id', $me->id))
                        ->orWhereIn('course_id', (clone $courses)->where(fn ($c) => $c
                            ->where('owner_membership_id', $me->id)
                            ->orWhereHas('instructors', fn ($i) => $i->where('membership_id', $me->id)
                                ->when($grant->scope === 'own', fn ($x) => $x->where('role', 'lead')))));
                }
            }
        });
    }
}
