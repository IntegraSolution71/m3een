<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 step 1: the at-risk students list.
 *
 * - academy_settings.at_risk_inactive_days: days without learning activity
 *   after which a student counts as inactive (default 7).
 * - academy_settings.at_risk_parent_alerts: also tell linked parents in the
 *   weekly digest (off by default).
 * - m3een_tenants_with_active_enrollments(): ids of academies that have at
 *   least one active enrollment, for the weekly digest. Ids only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('at_risk_inactive_days')->default(7);
            $table->boolean('at_risk_parent_alerts')->default(false);
        });
        DB::statement('ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_at_risk_days_check CHECK (at_risk_inactive_days BETWEEN 3 AND 60)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION m3een_tenants_with_active_enrollments()
            RETURNS TABLE (tenant_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT DISTINCT e.tenant_id FROM enrollments e WHERE e.status = 'active'
            $$;
            ALTER FUNCTION m3een_tenants_with_active_enrollments() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_tenants_with_active_enrollments() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_tenants_with_active_enrollments() TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_tenants_with_active_enrollments()');
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT IF EXISTS academy_settings_at_risk_days_check');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn(['at_risk_inactive_days', 'at_risk_parent_alerts']);
        });
    }
};
