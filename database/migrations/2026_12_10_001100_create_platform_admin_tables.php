<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 7: the Super Admin console and institutional administration.
 *
 * - platform_settings: platform configuration edited by Bedaya staff.
 * - support_tickets, support_ticket_messages: an academy's conversations
 *   with M3een support. They belong to the academy (tenant_id, RLS).
 * - support_access_grants: the academy's explicit, time-limited permission
 *   for M3een support to read its data.
 * - academy_invitations: staff invitations by e-mail, with a one-time token.
 * - SECURITY DEFINER functions for the console: ids, metadata and totals
 *   across academies, never lesson, exam or student content.
 * - The two new academy permissions (roles.manage, support.tickets) are
 *   added to the default roles of every existing academy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->jsonb('value')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
        DB::statement('REVOKE DELETE, TRUNCATE ON platform_settings FROM m3een_app');

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('number', 20);
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 200);
            $table->string('category', 16)->default('other');
            $table->string('priority', 8)->default('normal');
            $table->string('status', 12)->default('open');
            $table->uuid('assigned_staff_id')->nullable();
            $table->timestamp('last_message_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique('number');
            $table->index(['status', 'last_message_at']);
        });
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_category_check CHECK (category IN ('billing', 'technical', 'domains', 'payments', 'account', 'other'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_priority_check CHECK (priority IN ('low', 'normal', 'high', 'urgent'))");
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_check CHECK (status IN ('open', 'answered', 'closed'))");
        Rls::protectTenantTable('support_tickets');
        DB::statement('REVOKE DELETE, TRUNCATE ON support_tickets FROM m3een_app');

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('ticket_id');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('side', 8);
            $table->text('body');
            // A staff-only note: never shown to the academy.
            $table->boolean('internal')->default(false);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'ticket_id', 'created_at']);
        });
        DB::statement("ALTER TABLE support_ticket_messages ADD CONSTRAINT support_ticket_messages_side_check CHECK (side IN ('academy', 'staff'))");
        DB::statement("ALTER TABLE support_ticket_messages ADD CONSTRAINT support_ticket_messages_internal_check CHECK (NOT internal OR side = 'staff')");
        Rls::tenantForeignKey('support_ticket_messages', 'ticket_id', 'support_tickets', 'CASCADE');
        Rls::protectTenantTable('support_ticket_messages');
        // A message, once sent, is a record of the conversation.
        DB::statement('REVOKE UPDATE, DELETE, TRUNCATE ON support_ticket_messages FROM m3een_app');

        Schema::create('support_access_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // The staff member who asked; NULL when the academy offered access itself.
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 500);
            $table->uuid('ticket_id')->nullable();
            $table->unsignedSmallInteger('hours');
            $table->string('status', 10)->default('requested');
            $table->uuid('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'expires_at']);
        });
        DB::statement("ALTER TABLE support_access_grants ADD CONSTRAINT support_access_grants_status_check CHECK (status IN ('requested', 'active', 'declined', 'revoked', 'withdrawn'))");
        DB::statement('ALTER TABLE support_access_grants ADD CONSTRAINT support_access_grants_hours_check CHECK (hours BETWEEN 1 AND 168)');
        DB::statement("ALTER TABLE support_access_grants ADD CONSTRAINT support_access_grants_active_has_expiry CHECK (status <> 'active' OR expires_at IS NOT NULL)");
        Rls::tenantForeignKey('support_access_grants', 'ticket_id', 'support_tickets', 'SET NULL (ticket_id)');
        Rls::tenantForeignKey('support_access_grants', 'decided_by', 'memberships', 'SET NULL (decided_by)');
        Rls::protectTenantTable('support_access_grants');
        DB::statement('REVOKE DELETE, TRUNCATE ON support_access_grants FROM m3een_app');

        Schema::create('academy_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('email', 255);
            $table->uuid('role_id');
            $table->uuid('branch_id')->nullable();
            $table->uuid('department_id')->nullable();
            // SHA-256 of the token sent by e-mail; the token itself is never stored.
            $table->char('token_hash', 64)->unique();
            $table->uuid('invited_by')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->uuid('accepted_membership_id')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'email']);
        });
        DB::statement('ALTER TABLE academy_invitations ADD CONSTRAINT academy_invitations_email_lower CHECK (email = lower(email))');
        Rls::tenantForeignKey('academy_invitations', 'role_id', 'roles', 'CASCADE');
        Rls::tenantForeignKey('academy_invitations', 'branch_id', 'branches', 'CASCADE');
        Rls::tenantForeignKey('academy_invitations', 'department_id', 'departments', 'CASCADE');
        Rls::tenantForeignKey('academy_invitations', 'invited_by', 'memberships', 'SET NULL (invited_by)');
        Rls::tenantForeignKey('academy_invitations', 'accepted_membership_id', 'memberships', 'SET NULL (accepted_membership_id)');
        Rls::protectTenantTable('academy_invitations');

        $this->functions();
        $this->grantNewPermissionsToExistingAcademies();
    }

    /**
     * SECURITY DEFINER functions owned by m3een_resolver, for the Super
     * Admin console. Each returns metadata or totals across academies.
     */
    private function functions(): void
    {
        DB::unprepared(<<<'SQL'
            GRANT SELECT (id, slug, name, type, status, created_at, default_locale) ON tenants TO m3een_resolver;
            GRANT SELECT (tenant_id, id, status) ON memberships TO m3een_resolver;
            GRANT SELECT (tenant_id, membership_id, role_id) ON membership_roles TO m3een_resolver;
            GRANT SELECT (tenant_id, id, key) ON roles TO m3een_resolver;
            GRANT SELECT (tenant_id, status, deleted_at) ON courses TO m3een_resolver;
            GRANT SELECT (id, tenant_id, host, kind, dns_status, cert_status, is_primary, verified_at, last_checked_at, last_error, created_at) ON tenant_domains TO m3een_resolver;
            GRANT SELECT ON support_tickets TO m3een_resolver;
            GRANT SELECT ON support_access_grants TO m3een_resolver;
            GRANT SELECT (tenant_id, status, provider, currency, total_minor, paid_minor, refunded_minor, paid_at, created_at) ON orders TO m3een_resolver;
            GRANT SELECT (tenant_id, provider, mode, status, is_enabled, last_error, verified_at) ON payment_gateway_accounts TO m3een_resolver;
            GRANT SELECT (tenant_id, status) ON payment_webhook_events TO m3een_resolver;
            GRANT SELECT (tenant_id, resolved_at) ON payment_reconciliation_issues TO m3een_resolver;
            GRANT SELECT ON audit_logs TO m3een_resolver;
            GRANT SELECT (id, name, email) ON users TO m3een_resolver;

            -- Every academy with its type, state, plan and counts.
            CREATE OR REPLACE FUNCTION m3een_platform_tenant_directory()
            RETURNS TABLE (
                tenant_id uuid, slug text, name text, type text, status text, created_at timestamptz, default_locale text,
                plan_code text, subscription_status text, members bigint, students bigint, staff bigint,
                courses bigint, published_courses bigint, custom_domains bigint, open_tickets bigint,
                support_access_until timestamptz, owner_name text, owner_email text
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT t.id, t.slug::text, t.name::text, t.type::text, t.status::text, t.created_at, t.default_locale::text,
                    p.code::text, s.status::text,
                    (SELECT count(*) FROM memberships m WHERE m.tenant_id = t.id AND m.status = 'active'),
                    (SELECT count(DISTINCT mr.membership_id) FROM membership_roles mr JOIN roles r ON r.id = mr.role_id AND r.tenant_id = mr.tenant_id
                        WHERE mr.tenant_id = t.id AND r.key = 'student'),
                    (SELECT count(DISTINCT mr.membership_id) FROM membership_roles mr JOIN roles r ON r.id = mr.role_id AND r.tenant_id = mr.tenant_id
                        WHERE mr.tenant_id = t.id AND r.key NOT IN ('student', 'parent')),
                    (SELECT count(*) FROM courses c WHERE c.tenant_id = t.id AND c.deleted_at IS NULL),
                    (SELECT count(*) FROM courses c WHERE c.tenant_id = t.id AND c.deleted_at IS NULL AND c.status = 'published'),
                    (SELECT count(*) FROM tenant_domains d WHERE d.tenant_id = t.id AND d.kind = 'custom'),
                    (SELECT count(*) FROM support_tickets k WHERE k.tenant_id = t.id AND k.status <> 'closed'),
                    (SELECT max(g.expires_at) FROM support_access_grants g WHERE g.tenant_id = t.id AND g.status = 'active' AND g.expires_at > now()),
                    o.name::text, o.email::text
                FROM tenants t
                LEFT JOIN subscriptions s ON s.tenant_id = t.id
                LEFT JOIN plans p ON p.id = s.plan_id
                LEFT JOIN LATERAL (
                    SELECT u.name, u.email FROM membership_roles mr
                    JOIN roles r ON r.id = mr.role_id AND r.tenant_id = mr.tenant_id
                    JOIN memberships m ON m.id = mr.membership_id AND m.tenant_id = mr.tenant_id
                    JOIN users u ON u.id = m.user_id
                    WHERE mr.tenant_id = t.id AND r.key = 'owner'
                    ORDER BY m.id LIMIT 1
                ) o ON true
                ORDER BY t.created_at DESC
            $$;
            GRANT SELECT (tenant_id, user_id) ON memberships TO m3een_resolver;
            ALTER FUNCTION m3een_platform_tenant_directory() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_tenant_directory() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_tenant_directory() TO m3een_app;

            -- Every domain with its verification and certificate state.
            CREATE OR REPLACE FUNCTION m3een_platform_domains()
            RETURNS TABLE (
                id uuid, tenant_id uuid, slug text, name text, host text, kind text, dns_status text, cert_status text,
                is_primary boolean, verified_at timestamptz, last_checked_at timestamptz, last_error text, created_at timestamptz
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT d.id, d.tenant_id, t.slug::text, t.name::text, d.host::text, d.kind::text, d.dns_status::text, d.cert_status::text,
                       d.is_primary, d.verified_at, d.last_checked_at, d.last_error::text, d.created_at
                FROM tenant_domains d JOIN tenants t ON t.id = d.tenant_id
                ORDER BY (d.kind = 'custom') DESC, d.created_at DESC
            $$;
            ALTER FUNCTION m3een_platform_domains() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_domains() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_domains() TO m3een_app;

            -- Academy payments, totals only: orders per academy, gateway and
            -- currency in a period. Student names and items are never read.
            CREATE OR REPLACE FUNCTION m3een_platform_payment_totals(p_from timestamptz, p_to timestamptz)
            RETURNS TABLE (
                tenant_id uuid, slug text, name text, provider text, currency text,
                orders bigint, paid_orders bigint, failed_orders bigint, paid_minor bigint, refunded_minor bigint
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT o.tenant_id, t.slug::text, t.name::text, coalesce(o.provider, '')::text, o.currency::text,
                       count(*), count(*) FILTER (WHERE o.paid_at IS NOT NULL), count(*) FILTER (WHERE o.status = 'failed'),
                       coalesce(sum(o.paid_minor), 0)::bigint, coalesce(sum(o.refunded_minor), 0)::bigint
                FROM orders o JOIN tenants t ON t.id = o.tenant_id
                WHERE o.created_at >= p_from AND o.created_at < p_to
                GROUP BY 1, 2, 3, 4, 5
                ORDER BY 9 DESC
            $$;
            ALTER FUNCTION m3een_platform_payment_totals(timestamptz, timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_payment_totals(timestamptz, timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_payment_totals(timestamptz, timestamptz) TO m3een_app;

            -- Each academy's gateway connections and their health: failed
            -- webhooks and open reconciliation issues, as counts.
            CREATE OR REPLACE FUNCTION m3een_platform_gateway_health()
            RETURNS TABLE (
                tenant_id uuid, slug text, name text, provider text, mode text, status text, is_enabled boolean,
                last_error text, verified_at timestamptz, failed_webhooks bigint, open_issues bigint
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT a.tenant_id, t.slug::text, t.name::text, a.provider::text, a.mode::text, a.status::text, a.is_enabled,
                       left(a.last_error, 200)::text, a.verified_at,
                       (SELECT count(*) FROM payment_webhook_events w WHERE w.tenant_id = a.tenant_id AND w.status = 'failed'),
                       (SELECT count(*) FROM payment_reconciliation_issues i WHERE i.tenant_id = a.tenant_id AND i.resolved_at IS NULL)
                FROM payment_gateway_accounts a JOIN tenants t ON t.id = a.tenant_id
                ORDER BY (a.status = 'failed') DESC, t.name
            $$;
            ALTER FUNCTION m3een_platform_gateway_health() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_gateway_health() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_gateway_health() TO m3een_app;

            -- The support queue across academies (no message bodies).
            CREATE OR REPLACE FUNCTION m3een_platform_ticket_queue()
            RETURNS TABLE (
                id uuid, tenant_id uuid, slug text, academy text, number text, subject text, category text, priority text,
                status text, assigned_staff_id uuid, last_message_at timestamptz, created_at timestamptz
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT k.id, k.tenant_id, t.slug::text, t.name::text, k.number::text, k.subject::text, k.category::text, k.priority::text,
                       k.status::text, k.assigned_staff_id, k.last_message_at, k.created_at
                FROM support_tickets k JOIN tenants t ON t.id = k.tenant_id
                ORDER BY (k.status = 'closed'), (k.status = 'answered'),
                         CASE k.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,
                         k.last_message_at
            $$;
            ALTER FUNCTION m3een_platform_ticket_queue() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_ticket_queue() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_ticket_queue() TO m3een_app;

            -- Support access requests and grants across academies.
            CREATE OR REPLACE FUNCTION m3een_platform_support_grants()
            RETURNS TABLE (
                id uuid, tenant_id uuid, slug text, academy text, requested_by uuid, reason text, hours int,
                status text, decided_at timestamptz, expires_at timestamptz, revoked_at timestamptz, created_at timestamptz
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT g.id, g.tenant_id, t.slug::text, t.name::text, g.requested_by, g.reason::text, g.hours::int,
                       g.status::text, g.decided_at, g.expires_at, g.revoked_at, g.created_at
                FROM support_access_grants g JOIN tenants t ON t.id = g.tenant_id
                ORDER BY g.created_at DESC
                LIMIT 500
            $$;
            ALTER FUNCTION m3een_platform_support_grants() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_support_grants() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_support_grants() TO m3een_app;

            -- Platform events (no academy) from the audit log. Academy events
            -- stay readable only inside their academy.
            CREATE OR REPLACE FUNCTION m3een_platform_audit_events(p_from timestamptz, p_to timestamptz, p_action text, p_limit int)
            RETURNS TABLE (
                id uuid, actor_user_id uuid, actor_name text, action text, entity_type text, entity_id text,
                before jsonb, after jsonb, ip text, created_at timestamptz
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT a.id, a.actor_user_id, u.name::text, a.action::text, a.entity_type::text, a.entity_id::text,
                       a.before, a.after, host(a.ip)::text, a.created_at
                FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_user_id
                WHERE a.tenant_id IS NULL
                  AND a.created_at >= p_from AND a.created_at < p_to
                  AND (p_action IS NULL OR a.action LIKE p_action || '%')
                ORDER BY a.created_at DESC
                LIMIT least(greatest(p_limit, 1), 1000)
            $$;
            ALTER FUNCTION m3een_platform_audit_events(timestamptz, timestamptz, text, int) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_audit_events(timestamptz, timestamptz, text, int) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_audit_events(timestamptz, timestamptz, text, int) TO m3een_app;

            -- Sign-in failures and lockouts across every host, grouped by
            -- address: how many attempts, against how many accounts.
            CREATE OR REPLACE FUNCTION m3een_platform_auth_failures(p_since timestamptz)
            RETURNS TABLE (ip text, failures bigint, lockouts bigint, accounts bigint, academies bigint, last_at timestamptz)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT coalesce(host(a.ip), '?')::text,
                       count(*) FILTER (WHERE a.action = 'auth.failed'),
                       count(*) FILTER (WHERE a.action = 'auth.lockout'),
                       count(DISTINCT lower(a.after->>'email')),
                       count(DISTINCT a.tenant_id),
                       max(a.created_at)
                FROM audit_logs a
                WHERE a.action IN ('auth.failed', 'auth.lockout') AND a.created_at >= p_since
                GROUP BY 1
                ORDER BY 2 DESC, 6 DESC
                LIMIT 100
            $$;
            ALTER FUNCTION m3een_platform_auth_failures(timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_auth_failures(timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_auth_failures(timestamptz) TO m3een_app;
        SQL);
    }

    /**
     * Existing academies already have their default roles; give those
     * roles the permissions this phase adds. The migrator is subject to
     * row-level security like the app, so each academy is written inside
     * its own scope. The academy list is read as m3een_resolver.
     */
    private function grantNewPermissionsToExistingAcademies(): void
    {
        $now = now();
        $catalog = config('m3een.permissions');
        DB::table('permissions')->upsert(collect(['roles.manage', 'support.tickets'])->map(fn ($key) => [
            'key' => $key,
            'realm' => 'academy',
            'module' => $catalog[$key][1],
            'description' => json_encode(['en' => $catalog[$key][2], 'ar' => $catalog[$key][3]], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ])->all(), ['key'], ['realm', 'module', 'description', 'updated_at']);

        DB::statement('SET LOCAL ROLE m3een_resolver');
        $tenantIds = DB::table('tenants')->pluck('id');
        DB::statement('RESET ROLE');

        foreach ($tenantIds as $tenantId) {
            DB::select("SELECT set_config('app.tenant_id', ?, true)", [$tenantId]);

            foreach (config('m3een.roles.academy') as $roleKey => $definition) {
                $roleId = DB::table('roles')->where('tenant_id', $tenantId)->where('key', $roleKey)->value('id');
                if ($roleId === null) {
                    continue;
                }

                foreach (['roles.manage', 'support.tickets'] as $permission) {
                    if (! isset($definition['permissions'][$permission])) {
                        continue;
                    }
                    DB::table('role_permissions')->insertOrIgnore([
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'role_id' => $roleId,
                        'permission_key' => $permission,
                        'scope' => $definition['permissions'][$permission],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        DB::select("SELECT set_config('app.tenant_id', '', true)");
    }

    public function down(): void
    {
        foreach ([
            'm3een_platform_auth_failures(timestamptz)',
            'm3een_platform_audit_events(timestamptz, timestamptz, text, int)',
            'm3een_platform_support_grants()',
            'm3een_platform_ticket_queue()',
            'm3een_platform_gateway_health()',
            'm3een_platform_payment_totals(timestamptz, timestamptz)',
            'm3een_platform_domains()',
            'm3een_platform_tenant_directory()',
        ] as $function) {
            DB::statement("DROP FUNCTION IF EXISTS {$function}");
        }

        foreach (['academy_invitations', 'support_access_grants', 'support_ticket_messages', 'support_tickets', 'platform_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
