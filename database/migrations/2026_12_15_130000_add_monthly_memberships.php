<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly memberships (Phase 2).
 *
 * A membership is a bundle that renews: the student pays again for each
 * period (bundles.access_days, for example 30 days) and every renewal
 * extends the access from where it ends, not from today. There is no
 * automatic card charge: the student renews by paying a normal order.
 *
 * - bundles.renews: the bundle is a membership. Needs access_days.
 * - enrollments.renewal_reminded_at: when the student was reminded that the
 *   membership ends soon; cleared by each renewal.
 * - m3een_memberships_due_for_reminder(at): ids of memberships ending within
 *   three days that have not had a reminder, for the scheduled command.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bundles', function (Blueprint $table) {
            $table->boolean('renews')->default(false);
        });
        DB::statement('ALTER TABLE bundles ADD CONSTRAINT bundles_renews_period_check CHECK (NOT renews OR access_days IS NOT NULL)');

        Schema::table('enrollments', function (Blueprint $table) {
            $table->timestamp('renewal_reminded_at')->nullable();
        });

        DB::unprepared(<<<'SQL'
            GRANT SELECT (tenant_id, id, renews) ON bundles TO m3een_resolver;
            GRANT SELECT (tenant_id, student_membership_id, bundle_id, status, expires_at, renewal_reminded_at) ON enrollments TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_memberships_due_for_reminder(at timestamptz)
            RETURNS TABLE (tenant_id uuid, membership_id uuid, bundle_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT e.tenant_id, e.student_membership_id, e.bundle_id
                FROM enrollments e
                JOIN bundles b ON b.id = e.bundle_id AND b.tenant_id = e.tenant_id
                WHERE b.renews
                  AND e.status IN ('active', 'completed')
                  AND e.renewal_reminded_at IS NULL
                  AND e.expires_at > at
                  AND e.expires_at <= at + interval '3 days'
                GROUP BY e.tenant_id, e.student_membership_id, e.bundle_id
                LIMIT 2000
            $$;
            ALTER FUNCTION m3een_memberships_due_for_reminder(timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_memberships_due_for_reminder(timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_memberships_due_for_reminder(timestamptz) TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_memberships_due_for_reminder(timestamptz)');
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropColumn('renewal_reminded_at'));
        DB::statement('ALTER TABLE bundles DROP CONSTRAINT IF EXISTS bundles_renews_period_check');
        Schema::table('bundles', fn (Blueprint $table) => $table->dropColumn('renews'));
    }
};
