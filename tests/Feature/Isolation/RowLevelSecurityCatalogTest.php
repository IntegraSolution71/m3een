<?php

namespace Tests\Feature\Isolation;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Isolation test 1 (architecture doc): every table with a tenant_id column
 * has row-level security enabled and forced, with the tenant_isolation
 * policy. A new tenant table without it fails the build.
 */
class RowLevelSecurityCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_tenant_table_has_forced_row_level_security_and_the_isolation_policy(): void
    {
        $tables = DB::select(<<<'SQL'
            SELECT c.relname AS table_name,
                   c.relrowsecurity AS rls,
                   c.relforcerowsecurity AS forced,
                   EXISTS (
                       SELECT 1 FROM pg_policy p
                       WHERE p.polrelid = c.oid AND p.polname = 'tenant_isolation'
                   ) AS has_policy
            FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
            WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p')
            ORDER BY c.relname
        SQL);

        $this->assertGreaterThanOrEqual(10, count($tables), 'Expected the tenant tables to be found.');

        $unprotected = collect($tables)
            ->reject(fn ($t) => $t->rls && $t->forced && $t->has_policy)
            ->pluck('table_name')
            ->all();

        $this->assertSame([], $unprotected, 'Tenant tables without forced row-level security: '.implode(', ', $unprotected));
    }

    public function test_the_tenants_table_itself_is_protected(): void
    {
        $row = DB::selectOne("SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE relname = 'tenants'");

        $this->assertTrue($row->relrowsecurity);
        $this->assertTrue($row->relforcerowsecurity);
    }

    public function test_the_application_role_cannot_bypass_row_level_security(): void
    {
        $role = DB::selectOne('SELECT rolname, rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user');

        $this->assertSame('m3een_app', $role->rolname);
        $this->assertFalse($role->rolsuper);
        $this->assertFalse($role->rolbypassrls);

        $owned = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tableowner = current_user");
        $this->assertSame([], $owned, 'The application role must not own any table.');
    }

    public function test_the_application_role_has_no_rights_on_audit_partitions(): void
    {
        $partitions = DB::select(<<<'SQL'
            SELECT c.relname FROM pg_inherits i
            JOIN pg_class c ON c.oid = i.inhrelid
            JOIN pg_class p ON p.oid = i.inhparent
            WHERE p.relname = 'audit_logs'
        SQL);

        $this->assertNotEmpty($partitions);

        foreach ($partitions as $partition) {
            $can = DB::selectOne('SELECT has_table_privilege(current_user, ?, ?) AS ok', [$partition->relname, 'SELECT']);
            $this->assertFalse($can->ok, "m3een_app can read {$partition->relname} directly.");
        }
    }
}
