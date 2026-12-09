<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use Illuminate\Support\Facades\DB;

/**
 * Turns an audience into member ids. Only active members are returned.
 */
class Audience
{
    /** @return list<string> students with access to the course now */
    public function courseStudents(string $courseId): array
    {
        return $this->active(Enrollment::query()
            ->where('course_id', $courseId)
            ->whereIn('status', [Enrollment::STATUS_ACTIVE, Enrollment::STATUS_COMPLETED])
            ->where('starts_at', '<=', now())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->pluck('student_membership_id')
            ->all());
    }

    /** @return list<string> */
    public function classStudents(string $classGroupId): array
    {
        return $this->active(ClassGroupMember::query()
            ->where('class_group_id', $classGroupId)
            ->pluck('student_membership_id')
            ->all());
    }

    /**
     * @param  list<string>  $studentIds
     * @return list<string> their verified parents
     */
    public function parentsOf(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return $this->active(GuardianLink::query()
            ->whereIn('student_membership_id', $studentIds)
            ->whereNotNull('verified_at')
            ->pluck('parent_membership_id')
            ->all());
    }

    /**
     * @param  list<string>|null  $roles  role keys, or null for everyone
     * @param  list<string>  $exceptRoles  members holding only these roles are left out
     * @return list<string>
     */
    public function withRoles(?array $roles, array $exceptRoles = []): array
    {
        $query = DB::table('membership_roles as mr')
            ->join('roles as r', function ($join) {
                $join->on('r.id', '=', 'mr.role_id')->on('r.tenant_id', '=', 'mr.tenant_id');
            })
            ->when($roles !== null, fn ($q) => $q->whereIn('r.key', $roles))
            ->when($exceptRoles !== [], fn ($q) => $q->whereNotIn('r.key', $exceptRoles));

        return $this->active($query->distinct()->pluck('mr.membership_id')->all());
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<string>
     */
    private function active(array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));

        if ($ids === []) {
            return [];
        }

        return array_values(Membership::query()
            ->whereIn('id', $ids)
            ->where('status', Membership::STATUS_ACTIVE)
            ->pluck('id')
            ->map(fn ($id): string => (string) $id)
            ->all());
    }
}
