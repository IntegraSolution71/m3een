<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Phase 4, part 4: the academy's own Zoom connection, live sessions and
| who attended them, announcements, in-app notifications and each
| member's email preference.
|
| Every table is a tenant table with forced row-level security, and every
| reference to another tenant table is a composite (tenant_id, id) key.
| Secrets (Zoom credentials, webhook token, host links, passcodes) are
| encrypted by the application before they reach the database.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('provider', 16);
            $table->string('status', 16)->default('pending');
            // Encrypted JSON: account id, client id, client secret.
            $table->text('credentials_enc');
            // Encrypted: the secret token that signs the provider's webhooks.
            $table->text('webhook_secret_enc')->nullable();
            $table->string('external_account_email', 255)->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->uuid('connected_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'provider']);
        });
        DB::statement("ALTER TABLE integration_accounts ADD CONSTRAINT integration_accounts_provider_check CHECK (provider IN ('zoom'))");
        DB::statement("ALTER TABLE integration_accounts ADD CONSTRAINT integration_accounts_status_check CHECK (status IN ('pending', 'active', 'failed'))");
        Rls::protectTenantTable('integration_accounts');
        Rls::tenantForeignKey('integration_accounts', 'connected_by', 'memberships', 'SET NULL (connected_by)');

        Schema::create('live_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            // Who is invited: a course's students, or a class's students.
            $table->uuid('course_id')->nullable();
            $table->uuid('class_group_id')->nullable();
            $table->uuid('class_session_id')->nullable();
            $table->uuid('host_membership_id')->nullable();
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('duration_minutes');
            // zoom: a meeting M3een created on the academy's Zoom account;
            // link: any meeting link the teacher pastes (Meet, Teams, ...).
            $table->string('provider', 16);
            $table->string('provider_meeting_id', 64)->nullable();
            $table->text('join_url')->nullable();
            $table->text('passcode_enc')->nullable();
            $table->string('status', 16)->default('scheduled');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->text('recording_url')->nullable();
            $table->text('recording_passcode_enc')->nullable();
            $table->timestamp('recording_ready_at')->nullable();
            $table->timestamp('reminder_sent_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'starts_at']);
        });
        DB::statement("ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_provider_check CHECK (provider IN ('zoom', 'link'))");
        DB::statement("ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_status_check CHECK (status IN ('scheduled', 'live', 'ended', 'cancelled'))");
        DB::statement('ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_audience_check CHECK (course_id IS NOT NULL OR class_group_id IS NOT NULL)');
        DB::statement('ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_duration_check CHECK (duration_minutes BETWEEN 5 AND 600)');
        DB::statement('CREATE UNIQUE INDEX live_sessions_meeting_unique ON live_sessions (tenant_id, provider, provider_meeting_id) WHERE provider_meeting_id IS NOT NULL');
        Rls::protectTenantTable('live_sessions');
        Rls::tenantForeignKey('live_sessions', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('live_sessions', 'class_group_id', 'class_groups', 'CASCADE');
        // A class meeting must be a meeting of the same class.
        DB::statement('ALTER TABLE live_sessions ADD CONSTRAINT live_sessions_class_session_fk FOREIGN KEY (tenant_id, class_group_id, class_session_id) REFERENCES class_sessions (tenant_id, class_group_id, id) ON DELETE SET NULL (class_session_id)');
        Rls::tenantForeignKey('live_sessions', 'host_membership_id', 'memberships', 'SET NULL (host_membership_id)');
        Rls::tenantForeignKey('live_sessions', 'created_by', 'memberships', 'SET NULL (created_by)');

        // The column existed since part 2; it now gets its key.
        Rls::tenantForeignKey('class_sessions', 'live_session_id', 'live_sessions', 'SET NULL (live_session_id)');

        Schema::create('live_session_attendees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('live_session_id');
            $table->uuid('membership_id')->nullable();
            // The member's id, or the Zoom participant's email or name.
            $table->string('participant_key', 255);
            $table->string('display_name', 200)->nullable();
            $table->timestamp('first_joined_at')->nullable();
            $table->timestamp('last_left_at')->nullable();
            // Zoom join and leave times, keyed by join time, so a repeated
            // webhook never counts a stretch twice.
            $table->jsonb('segments')->default('{}');
            $table->unsignedInteger('minutes')->default(0);
            // Clicked "join" in M3een (link meetings report nothing else).
            $table->timestamp('clicked_join_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'live_session_id', 'participant_key']);
        });
        Rls::protectTenantTable('live_session_attendees');
        Rls::tenantForeignKey('live_session_attendees', 'live_session_id', 'live_sessions', 'CASCADE');
        Rls::tenantForeignKey('live_session_attendees', 'membership_id', 'memberships', 'SET NULL (membership_id)');

        Schema::create('announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('author_membership_id')->nullable();
            $table->string('audience', 16);
            $table->uuid('course_id')->nullable();
            $table->uuid('class_group_id')->nullable();
            $table->boolean('include_parents')->default(false);
            $table->string('title', 200);
            $table->text('body');
            $table->boolean('send_email')->default(false);
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_audience_check CHECK (audience IN ('academy', 'students', 'parents', 'staff', 'course', 'class'))");
        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_target_check CHECK ((audience = 'course') = (course_id IS NOT NULL) AND (audience = 'class') = (class_group_id IS NOT NULL))");
        Rls::protectTenantTable('announcements');
        Rls::tenantForeignKey('announcements', 'author_membership_id', 'memberships', 'SET NULL (author_membership_id)');
        Rls::tenantForeignKey('announcements', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('announcements', 'class_group_id', 'class_groups', 'CASCADE');

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('membership_id');
            $table->string('type', 40);
            // Values for the translated title and text, and a link.
            $table->jsonb('data');
            $table->string('url', 500)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'membership_id', 'read_at']);
        });
        Rls::protectTenantTable('notifications');
        Rls::tenantForeignKey('notifications', 'membership_id', 'memberships', 'CASCADE');

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('membership_id');
            $table->boolean('email_enabled')->default(true);
            // Types the member does not want by email.
            $table->jsonb('email_muted_types')->default('[]');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'membership_id']);
        });
        Rls::protectTenantTable('notification_preferences');
        Rls::tenantForeignKey('notification_preferences', 'membership_id', 'memberships', 'CASCADE');

        DB::unprepared(<<<'SQL'
            -- A Zoom webhook arrives on app.m3een.io with the integration
            -- account id in its address. This returns the academy it belongs
            -- to and nothing else; the signature is then checked with that
            -- account's secret, inside that academy's scope.
            GRANT SELECT (tenant_id, id, provider) ON integration_accounts TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_integration_owner(p_id uuid, p_provider text)
            RETURNS uuid
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT i.tenant_id FROM integration_accounts i
                WHERE i.id = p_id AND i.provider = p_provider
                LIMIT 1
            $$;
            ALTER FUNCTION m3een_integration_owner(uuid, text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_integration_owner(uuid, text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_integration_owner(uuid, text) TO m3een_app;

            -- Live sessions starting within the hour that have had no
            -- reminder yet: ids only, for the scheduled reminder command.
            GRANT SELECT (tenant_id, id, status, starts_at, reminder_sent_at) ON live_sessions TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_live_sessions_due_for_reminder()
            RETURNS TABLE (tenant_id uuid, live_session_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT s.tenant_id, s.id FROM live_sessions s
                WHERE s.status = 'scheduled'
                  AND s.reminder_sent_at IS NULL
                  AND s.starts_at > now()
                  AND s.starts_at <= now() + interval '60 minutes'
                ORDER BY s.starts_at
                LIMIT 1000
            $$;
            ALTER FUNCTION m3een_live_sessions_due_for_reminder() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_live_sessions_due_for_reminder() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_live_sessions_due_for_reminder() TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_live_sessions_due_for_reminder()');
        DB::statement('DROP FUNCTION IF EXISTS m3een_integration_owner(uuid, text)');
        DB::statement('ALTER TABLE class_sessions DROP CONSTRAINT IF EXISTS class_sessions_live_session_id_tenant_fk');

        foreach (['notification_preferences', 'notifications', 'announcements', 'live_session_attendees', 'live_sessions', 'integration_accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
