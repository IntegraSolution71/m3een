<?php

namespace App\Modules\Classes\Services;

use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may run a class and take its attendance (attendance.manage) or
 * look at it (attendance.view), following the grant's scope: all, the
 * class's branch, or classes they teach (own, assigned).
 */
class ClassAccess
{
    public function __construct(private readonly Authorizer $authorizer) {}

    public function can(?Membership $me, string $permission, ClassGroup $group): bool
    {
        return $me !== null && $this->authorizer->allows($me, $permission, $group->scopeFor());
    }

    public function canView(?Membership $me, ClassGroup $group): bool
    {
        return $this->can($me, 'attendance.manage', $group)
            || ($me !== null && $this->authorizer->allowsEverywhere($me, 'attendance.view'));
    }

    /**
     * @param  Builder<ClassGroup>  $query
     * @return Builder<ClassGroup>
     */
    public function scopeManageable(Builder $query, Membership $me, string $permission = 'attendance.manage'): Builder
    {
        $grants = array_filter($this->authorizer->grants($me), fn ($g) => $g->permission === $permission);

        if ($grants === []) {
            return $query->whereRaw('false');
        }

        foreach ($grants as $grant) {
            if ($grant->scope === 'all') {
                return $query;
            }
        }

        $branchIds = $this->authorizer->branchIds($me, $permission) ?? [];

        return $query->where(function (Builder $q) use ($grants, $me, $branchIds) {
            $q->whereIn('branch_id', $branchIds ?: ['00000000-0000-0000-0000-000000000000']);
            foreach ($grants as $grant) {
                if (in_array($grant->scope, ['own', 'assigned'], true)) {
                    $q->orWhere('teacher_membership_id', $me->id);
                }
            }
        });
    }

    /**
     * The classes listed for a member: those they manage, or every class
     * for attendance.view across the academy (support staff).
     *
     * @return Builder<ClassGroup>
     */
    public function listable(Membership $me): Builder
    {
        if ($this->authorizer->allowsEverywhere($me, 'attendance.view')) {
            return ClassGroup::query();
        }

        return $this->scopeManageable(ClassGroup::query(), $me);
    }

    /**
     * Branch ids a new class may be placed in; null means any.
     *
     * @return list<string>|null
     */
    public function branchesFor(Membership $me): ?array
    {
        return $this->authorizer->branchIds($me, 'attendance.manage');
    }

    /** Teaches only their own classes (no academy or branch grant). */
    public function ownOnly(Membership $me): bool
    {
        $branchIds = $this->branchesFor($me);

        return $branchIds !== null && $branchIds === [];
    }
}
