<?php

namespace App\Modules\People\Services;

use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Identity\Models\Membership;
use Illuminate\Support\Collection;

/**
 * Parent and child links. Staff with guardians.manage link a parent to a
 * student; links made by staff are verified at once. A parent only ever
 * sees children whose link is verified.
 */
class Guardians
{
    /** @return Collection<int, Membership> verified children of a parent */
    public function childrenOf(Membership $parent): Collection
    {
        return Membership::query()
            ->whereIn('id', GuardianLink::query()
                ->where('parent_membership_id', $parent->id)
                ->whereNotNull('verified_at')
                ->select('student_membership_id'))
            ->with('user:id,name,email')
            ->get();
    }

    public function isParentOf(?Membership $parent, Membership $child): bool
    {
        return $parent !== null && GuardianLink::query()
            ->where('parent_membership_id', $parent->id)
            ->where('student_membership_id', $child->id)
            ->whereNotNull('verified_at')
            ->exists();
    }
}
