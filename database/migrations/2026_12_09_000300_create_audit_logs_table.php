<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Append-only audit log, partitioned by month.
     *
     * Rows with a tenant_id are visible to that academy only. Rows without
     * one are platform events (sign-ups and sign-ins on app.m3een.io, staff
     * actions) and are not visible to any academy. Nobody can change or
     * delete a row: the app role has no UPDATE or DELETE right, and a
     * trigger refuses them for every role, including the table owner.
     */
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE audit_logs (
                id uuid NOT NULL,
                tenant_id uuid NULL REFERENCES tenants (id) ON DELETE RESTRICT,
                -- No foreign key: the log must outlive a deleted account.
                actor_user_id uuid NULL,
                acting_as uuid NULL,
                action varchar(64) NOT NULL,
                entity_type varchar(64) NULL,
                entity_id varchar(64) NULL,
                before jsonb NULL,
                after jsonb NULL,
                ip inet NULL,
                user_agent varchar(512) NULL,
                request_id varchar(64) NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (id, created_at)
            ) PARTITION BY RANGE (created_at);

            CREATE INDEX audit_logs_tenant_created_idx ON audit_logs (tenant_id, created_at DESC);
            CREATE INDEX audit_logs_entity_idx ON audit_logs (tenant_id, entity_type, entity_id);
            CREATE TABLE audit_logs_default PARTITION OF audit_logs DEFAULT;

            CREATE OR REPLACE FUNCTION m3een_audit_logs_immutable() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_logs is append-only' USING ERRCODE = 'insufficient_privilege';
            END
            $$;

            CREATE TRIGGER audit_logs_no_update BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION m3een_audit_logs_immutable();
            CREATE TRIGGER audit_logs_no_truncate BEFORE TRUNCATE ON audit_logs
                FOR EACH STATEMENT EXECUTE FUNCTION m3een_audit_logs_immutable();

            REVOKE ALL ON audit_logs FROM m3een_app;
            GRANT SELECT, INSERT ON audit_logs TO m3een_app;

            -- Creates the partition for one month with the same protection.
            -- Partitions are reached only through audit_logs; the app has no
            -- right on a partition itself, and each partition also carries
            -- row-level security in case a right is ever granted by mistake.
            CREATE OR REPLACE FUNCTION m3een_audit_logs_partition(p_month date) RETURNS text
            LANGUAGE plpgsql AS $$
            DECLARE
                v_start date := date_trunc('month', p_month)::date;
                v_name text := format('audit_logs_%s', to_char(v_start, 'YYYY_MM'));
            BEGIN
                IF to_regclass(v_name) IS NOT NULL THEN
                    RETURN v_name;
                END IF;
                EXECUTE format(
                    'CREATE TABLE %I PARTITION OF audit_logs FOR VALUES FROM (%L) TO (%L)',
                    v_name, v_start, (v_start + interval '1 month')::date
                );
                EXECUTE format('REVOKE ALL ON %I FROM m3een_app', v_name);
                EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', v_name);
                EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', v_name);
                EXECUTE format(
                    'CREATE POLICY tenant_isolation ON %I USING (tenant_id = NULLIF(current_setting(''app.tenant_id'', true), '''')::uuid) WITH CHECK (tenant_id IS NOT DISTINCT FROM NULLIF(current_setting(''app.tenant_id'', true), '''')::uuid)',
                    v_name
                );
                RETURN v_name;
            END
            $$;
            REVOKE ALL ON FUNCTION m3een_audit_logs_partition(date) FROM PUBLIC;
        SQL);

        Rls::enable('audit_logs');
        // Read: own academy only. Write: own academy, or a platform event
        // (tenant_id NULL) only when no academy is in scope.
        DB::statement(sprintf(
            'CREATE POLICY %1$s ON audit_logs USING (tenant_id = %2$s) WITH CHECK (tenant_id IS NOT DISTINCT FROM %2$s)',
            Rls::POLICY,
            Rls::CURRENT_TENANT,
        ));

        foreach (['audit_logs_default'] as $partition) {
            DB::statement("REVOKE ALL ON {$partition} FROM m3een_app");
            Rls::enable($partition);
            DB::statement(sprintf(
                'CREATE POLICY %1$s ON %2$s USING (tenant_id = %3$s) WITH CHECK (tenant_id IS NOT DISTINCT FROM %3$s)',
                Rls::POLICY,
                $partition,
                Rls::CURRENT_TENANT,
            ));
        }

        // This month and the next twelve. php artisan m3een:audit-partitions
        // (run on every deploy) keeps the window moving.
        for ($i = 0; $i <= 12; $i++) {
            DB::select('SELECT m3een_audit_logs_partition(?::date)', [now()->startOfMonth()->addMonths($i)->toDateString()]);
        }
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS audit_logs CASCADE');
        DB::statement('DROP FUNCTION IF EXISTS m3een_audit_logs_partition(date)');
        DB::statement('DROP FUNCTION IF EXISTS m3een_audit_logs_immutable()');
    }
};
