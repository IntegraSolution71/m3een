<?php

namespace App\Modules\Insights\Services;

use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Services\CourseAccess;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\Membership;

/**
 * Which courses a staff member's student insights cover.
 *
 * students.view or students.manage everywhere: every course (null). A
 * narrower staff grant (branch, own, assigned): the courses that grant
 * covers. Students and parents hold students.view for themselves only,
 * so they get false, like staff with neither permission.
 */
class InsightScope
{
    private const array PERMISSIONS = ['students.view', 'students.manage'];

    public function __construct(
        private readonly Authorizer $authorizer,
        private readonly CourseAccess $courses,
    ) {}

    /** @return list<string>|null|false */
    public function courseIds(Membership $me): array|null|false
    {
        foreach (self::PERMISSIONS as $permission) {
            if ($this->authorizer->allowsEverywhere($me, $permission)) {
                return null;
            }
        }

        $ids = [];
        $staff = false;
        foreach (self::PERMISSIONS as $permission) {
            $scoped = array_filter(
                $this->authorizer->grants($me),
                fn ($g) => $g->permission === $permission && in_array($g->scope, ['branch', 'own', 'assigned'], true),
            );
            if ($scoped === []) {
                continue;
            }
            $staff = true;
            $ids = [...$ids, ...$this->courses->scopeManageable(Course::query(), $me, $permission)->pluck('id')->all()];
        }

        return $staff ? array_values(array_unique(array_map('strval', $ids))) : false;
    }
}
