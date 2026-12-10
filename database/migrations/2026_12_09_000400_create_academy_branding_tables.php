<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: white-label academy. Files, academy settings (branding, contact,
 * email identity), editable pages, and the custom domain workflow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('disk', 32);
            $table->string('storage_key', 512);
            $table->string('purpose', 32);
            $table->string('original_name')->nullable();
            $table->string('mime', 127);
            $table->unsignedBigInteger('size_bytes');
            $table->uuid('uploaded_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });

        // A file's key must live under its own academy's prefix.
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_storage_key_prefix CHECK (storage_key LIKE 'tenants/' || tenant_id::text || '/%')");
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image'))");
        Rls::protectTenantTable('files');

        Schema::create('academy_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('tagline', 160)->nullable();
            $table->text('description')->nullable();
            $table->uuid('logo_file_id')->nullable();
            $table->uuid('favicon_file_id')->nullable();
            $table->string('primary_color', 7)->default('#0F766E');
            $table->string('accent_color', 7)->default('#F59E0B');
            $table->string('heading_font', 32)->default('ibm-plex-sans-arabic');
            $table->string('body_font', 32)->default('ibm-plex-sans-arabic');
            $table->string('contact_email')->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->string('contact_whatsapp', 32)->nullable();
            $table->string('contact_address', 500)->nullable();
            $table->jsonb('social_links')->default('{}');
            $table->string('email_from_name', 120)->nullable();
            $table->string('email_reply_to')->nullable();
            $table->boolean('show_m3een_footer')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });

        DB::statement("ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_colors_check CHECK (primary_color ~ '^#[0-9A-F]{6}$' AND accent_color ~ '^#[0-9A-F]{6}$')");
        Rls::protectTenantTable('academy_settings');
        Rls::tenantForeignKey('academy_settings', 'logo_file_id', 'files', 'SET NULL (logo_file_id)');
        Rls::tenantForeignKey('academy_settings', 'favicon_file_id', 'files', 'SET NULL (favicon_file_id)');

        Schema::create('pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 64);
            $table->string('locale', 5);
            $table->string('title', 160);
            $table->jsonb('blocks')->default('[]');
            $table->string('status', 16)->default('published');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'slug', 'locale']);
        });

        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_status_check CHECK (status IN ('draft', 'published'))");
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_slug_check CHECK (slug ~ '^[a-z0-9-]+$')");
        Rls::protectTenantTable('pages');

        // Custom domains. A host may be claimed (pending) by several academies,
        // so nobody can squat a domain they do not control; only the academy
        // that proves ownership through DNS gets it, and a verified host is
        // unique across M3een.
        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->dropUnique(['host']);
            $table->unique(['tenant_id', 'host']);
            $table->string('verification_token', 64)->nullable();
            $table->string('provider_ref', 64)->nullable();
            $table->timestamp('dns_verified_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 500)->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX tenant_domains_verified_host_unique ON tenant_domains (host) WHERE verified_at IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX tenant_domains_one_primary ON tenant_domains (tenant_id) WHERE is_primary');
        DB::statement("ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_dns_status_check CHECK (dns_status IN ('pending', 'active', 'failed'))");
        DB::statement("ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_cert_status_check CHECK (cert_status IN ('pending', 'active', 'failed'))");
        DB::statement('ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_primary_verified CHECK (NOT is_primary OR verified_at IS NOT NULL)');

        DB::unprepared(<<<'SQL'
            -- The resolver now orders by verification time, so a host that was
            -- verified first keeps serving even if data is ever inconsistent.
            CREATE OR REPLACE FUNCTION m3een_resolve_host(p_host text)
            RETURNS TABLE (tenant_id uuid, tenant_status text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT t.id, t.status::text
                FROM tenant_domains d
                JOIN tenants t ON t.id = d.tenant_id
                WHERE d.host = lower(p_host)
                  AND d.verified_at IS NOT NULL
                ORDER BY d.verified_at
                LIMIT 1
            $$;

            -- Whether an academy address is taken, for the sign-up form. Answers
            -- yes or no and nothing else.
            CREATE OR REPLACE FUNCTION m3een_slug_taken(p_slug text)
            RETURNS boolean
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT EXISTS (SELECT 1 FROM tenants WHERE slug = lower(p_slug))
            $$;
            ALTER FUNCTION m3een_slug_taken(text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_slug_taken(text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_slug_taken(text) TO m3een_app;

            -- Whether some academy already serves this host. Used to refuse a
            -- custom domain early; the unique index is the real guard.
            CREATE OR REPLACE FUNCTION m3een_host_in_use(p_host text)
            RETURNS boolean
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT EXISTS (SELECT 1 FROM tenant_domains WHERE host = lower(p_host) AND verified_at IS NOT NULL)
            $$;
            ALTER FUNCTION m3een_host_in_use(text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_host_in_use(text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_host_in_use(text) TO m3een_app;

            -- Custom domains the scheduler should check again: not yet live and
            -- added in the last 14 days. Returns ids only; each check then runs
            -- inside its own academy's scope.
            CREATE OR REPLACE FUNCTION m3een_domains_due_for_check()
            RETURNS TABLE (tenant_id uuid, domain_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT d.tenant_id, d.id
                FROM tenant_domains d
                WHERE d.kind = 'custom'
                  AND d.verified_at IS NULL
                  AND d.created_at > now() - interval '14 days'
                ORDER BY d.last_checked_at NULLS FIRST
                LIMIT 500
            $$;
            ALTER FUNCTION m3een_domains_due_for_check() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_domains_due_for_check() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_domains_due_for_check() TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_domains_due_for_check()');
        DB::statement('DROP FUNCTION IF EXISTS m3een_host_in_use(text)');
        DB::statement('DROP FUNCTION IF EXISTS m3een_slug_taken(text)');
        DB::statement('DROP INDEX IF EXISTS tenant_domains_one_primary');
        DB::statement('DROP INDEX IF EXISTS tenant_domains_verified_host_unique');
        DB::statement('ALTER TABLE tenant_domains DROP CONSTRAINT IF EXISTS tenant_domains_primary_verified');
        DB::statement('ALTER TABLE tenant_domains DROP CONSTRAINT IF EXISTS tenant_domains_cert_status_check');
        DB::statement('ALTER TABLE tenant_domains DROP CONSTRAINT IF EXISTS tenant_domains_dns_status_check');

        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'host']);
            $table->dropColumn(['verification_token', 'provider_ref', 'dns_verified_at', 'last_checked_at', 'last_error']);
            $table->unique('host');
        });

        Schema::dropIfExists('pages');
        Schema::dropIfExists('academy_settings');
        Schema::dropIfExists('files');
    }
};
