<?php

namespace App\Modules\Identity\Authorization;

/**
 * Describes the record an action touches, so scoped grants (branch, own,
 * assigned, self, children) can be checked against it.
 */
final readonly class ResourceScope
{
    /**
     * @param  string|null  $branchId  the branch the record belongs to
     * @param  string|null  $departmentId  the department the record belongs to
     * @param  string|null  $ownerMembershipId  who owns the record (own courses, own classes)
     * @param  list<string>  $assignedMembershipIds  who is assigned to it (teaching assistants)
     * @param  string|null  $subjectMembershipId  whose record it is (a student's own data)
     */
    public function __construct(
        public ?string $branchId = null,
        public ?string $departmentId = null,
        public ?string $ownerMembershipId = null,
        public array $assignedMembershipIds = [],
        public ?string $subjectMembershipId = null,
    ) {}

    public static function branch(?string $branchId, ?string $departmentId = null): self
    {
        return new self(branchId: $branchId, departmentId: $departmentId);
    }

    public static function subject(string $membershipId): self
    {
        return new self(subjectMembershipId: $membershipId);
    }
}
