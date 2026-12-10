<?php

namespace Tests\Feature\Isolation;

use App\Modules\Organization\Models\Branch;
use App\Modules\Tenancy\Exceptions\CrossTenantWrite;
use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 2 (architecture doc): with no tenant set, every tenant
 * table returns zero rows and inserts fail. Also covers writes into the
 * wrong tenant.
 */
class NoTenantScopeTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_every_tenant_table_returns_no_rows_without_a_tenant_in_scope(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $this->branch($a);
        $this->branch($b);

        $tables = collect(DB::select(<<<'SQL'
            SELECT c.relname FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id'
            WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND NOT c.relispartition
        SQL))->pluck('relname');

        // The rows exist: each academy sees its own.
        $this->assertSame(1, $this->inTenant($a, fn () => DB::table('branches')->count()));

        foreach ($tables as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} returned rows with no tenant in scope.");
        }

        $this->assertSame(0, DB::table('tenants')->count(), 'tenants returned rows with no tenant in scope.');
    }

    public function test_inserts_fail_without_a_tenant_in_scope(): void
    {
        $a = $this->academy('alpha');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security');

        DB::table('branches')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $a->id,
            'name' => json_encode(['en' => 'Sneaky']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_row_for_another_tenant_cannot_be_inserted_from_inside_a_tenant_scope(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('row-level security');

        $this->inTenant($a, fn () => DB::table('branches')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $b->id,
            'name' => json_encode(['en' => 'Planted']),
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    public function test_another_tenants_rows_cannot_be_updated_or_deleted_from_inside_a_tenant_scope(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');
        $bBranch = $this->branch($b, ['phone' => '+201000000000']);

        $updated = $this->inTenant($a, fn () => DB::table('branches')->where('id', $bBranch->id)->update(['phone' => 'hacked']));
        $deleted = $this->inTenant($a, fn () => DB::table('branches')->where('id', $bBranch->id)->delete());

        $this->assertSame(0, $updated);
        $this->assertSame(0, $deleted);
        $this->assertSame('+201000000000', $this->inTenant($b, fn () => DB::table('branches')->where('id', $bBranch->id)->value('phone')));
    }

    public function test_eloquent_refuses_tenant_models_without_a_tenant_in_scope(): void
    {
        $this->expectException(MissingTenantContext::class);

        Branch::query()->count();
    }

    public function test_eloquent_refuses_to_write_a_model_for_another_tenant(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->expectException(CrossTenantWrite::class);

        $this->inTenant($a, function () use ($b) {
            $branch = new Branch(['name' => ['en' => 'x']]);
            $branch->tenant_id = $b->id;
            $branch->save();
        });
    }
}
