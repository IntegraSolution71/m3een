<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Row-level security helpers used by migrations.
 *
 * Every tenant table gets the same policy, named tenant_isolation, so that a
 * catalog test can prove no tenant table was left unprotected. NULLIF turns
 * a missing setting into NULL, and NULL never equals a tenant id, so a
 * request without tenant scope sees no rows and cannot insert any.
 */
final class RowLevelSecurity
{
    public const string CURRENT_TENANT = "NULLIF(current_setting('app.tenant_id', true), '')::uuid";

    public const string CURRENT_USER = "NULLIF(current_setting('app.user_id', true), '')::uuid";

    public const string POLICY = 'tenant_isolation';

    public static function protectTenantTable(string $table): void
    {
        self::enable($table);

        DB::statement(sprintf(
            'CREATE POLICY %s ON %s USING (tenant_id = %s) WITH CHECK (tenant_id = %s)',
            self::POLICY,
            $table,
            self::CURRENT_TENANT,
            self::CURRENT_TENANT,
        ));
    }

    public static function enable(string $table): void
    {
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
    }

    /**
     * Adds the composite foreign key that stops a row in one tenant from
     * pointing at a row of another tenant: (tenant_id, column) must match
     * (tenant_id, id) in the referenced table.
     */
    public static function tenantForeignKey(
        string $table,
        string $column,
        string $references,
        string $onDelete = 'RESTRICT',
    ): void {
        DB::statement(sprintf(
            'ALTER TABLE %1$s ADD CONSTRAINT %1$s_%2$s_tenant_fk FOREIGN KEY (tenant_id, %2$s) REFERENCES %3$s (tenant_id, id) ON DELETE %4$s',
            $table,
            $column,
            $references,
            $onDelete,
        ));
    }
}
