<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type', 16);
            $table->string('slug', 63)->unique();
            $table->string('name');
            $table->string('status', 16)->default('trial');
            $table->string('default_locale', 5)->default('ar');
            $table->string('timezone', 64)->default('Africa/Cairo');
            // Points at a dedicated database for enterprise tenants later; null = shared.
            $table->string('db_connection_key', 64)->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_type_check CHECK (type IN ('individual', 'institution'))");
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('trial', 'active', 'past_due', 'read_only', 'suspended', 'cancelled'))");
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_slug_check CHECK (slug ~ '^[a-z0-9](?:[a-z0-9-]{1,61}[a-z0-9])?$')");

        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('host')->unique();
            $table->string('kind', 16);
            $table->string('dns_status', 16)->default('pending');
            $table->string('cert_status', 16)->default('pending');
            $table->boolean('is_primary')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });

        DB::statement("ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_kind_check CHECK (kind IN ('subdomain', 'custom'))");
        DB::statement('ALTER TABLE tenant_domains ADD CONSTRAINT tenant_domains_host_lower CHECK (host = lower(host))');

        Rls::protectTenantTable('tenant_domains');

        // The tenant resolver runs before any tenant is known, so it cannot go
        // through row-level security. It is the only door: a SECURITY DEFINER
        // function owned by m3een_resolver that answers one question (which
        // tenant serves this verified host) and nothing else.
        DB::unprepared(<<<'SQL'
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
                LIMIT 1
            $$;
            GRANT SELECT ON tenants, tenant_domains TO m3een_resolver;
            ALTER FUNCTION m3een_resolve_host(text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_resolve_host(text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_resolve_host(text) TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_resolve_host(text)');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
    }
};
