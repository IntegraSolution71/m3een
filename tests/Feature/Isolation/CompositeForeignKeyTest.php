<?php

namespace Tests\Feature\Isolation;

use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Organization\Models\Branch;
use App\Modules\Organization\Models\Department;
use Illuminate\Database\QueryException;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 4 (architecture doc): a row in A that references a B
 * record is refused by the composite foreign key, even when the code that
 * writes it is in A's scope and knows B's id.
 */
class CompositeForeignKeyTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_a_role_assignment_cannot_point_at_another_tenants_role(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $aMembership = $this->membershipOf($a, $this->ownerOf($a));
        $bRoleId = $this->inTenant($b, fn () => Role::query()->where('key', 'academy_admin')->value('id'));

        $this->assertForeignKeyViolation(fn () => $this->inTenant($a, fn () => MembershipRole::query()->create([
            'membership_id' => $aMembership->id,
            'role_id' => $bRoleId,
        ])));
    }

    public function test_a_role_assignment_cannot_point_at_another_tenants_membership(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $bMembership = $this->membershipOf($b, $this->ownerOf($b));
        $aRoleId = $this->inTenant($a, fn () => Role::query()->where('key', 'teacher')->value('id'));

        $this->assertForeignKeyViolation(fn () => $this->inTenant($a, fn () => MembershipRole::query()->create([
            'membership_id' => $bMembership->id,
            'role_id' => $aRoleId,
        ])));
    }

    public function test_a_department_cannot_belong_to_another_tenants_branch(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $bBranch = $this->branch($b);

        $this->assertForeignKeyViolation(fn () => $this->inTenant($a, fn () => Department::query()->create([
            'branch_id' => $bBranch->id,
            'name' => ['en' => 'Planted'],
        ])));
    }

    public function test_a_branch_manager_cannot_be_another_tenants_member(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $bMembership = $this->membershipOf($b, $this->ownerOf($b));

        $this->assertForeignKeyViolation(fn () => $this->inTenant($a, fn () => Branch::factory()->create([
            'manager_membership_id' => $bMembership->id,
        ])));
    }

    private function assertForeignKeyViolation(callable $write): void
    {
        try {
            $write();
            $this->fail('The cross-tenant reference was accepted.');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode(), $e->getMessage());
        }
    }
}
