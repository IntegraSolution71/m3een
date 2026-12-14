<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Academy website template: a third brand colour, a cover image, footer
 * text and showcase opt-in for academies; a compare-at price and the
 * course page's lists (what you will learn, requirements, who it is for).
 * Both tables already carry tenant_id and row-level security.
 *
 * m3een_public_showcase() lists, for the M3een website, the academies that
 * chose to be shown: public facts only (name, tagline, colour, address
 * slug, number of public courses), never members or content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->string('secondary_color', 7)->default('#2563EB');
            $table->uuid('hero_image_file_id')->nullable();
            $table->string('footer_about', 500)->nullable();
            $table->boolean('show_in_showcase')->default(false);
        });
        DB::statement("ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_secondary_color_check CHECK (secondary_color ~ '^#[0-9A-F]{6}$')");
        Rls::tenantForeignKey('academy_settings', 'hero_image_file_id', 'files', 'SET NULL (hero_image_file_id)');

        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedBigInteger('compare_price_minor')->nullable();
            $table->jsonb('outcomes')->default('[]');
            $table->jsonb('requirements')->default('[]');
            $table->jsonb('audience')->default('[]');
        });

        DB::unprepared(<<<'SQL'
            GRANT SELECT (tenant_id, tagline, primary_color, show_in_showcase) ON academy_settings TO m3een_resolver;
            GRANT SELECT (tenant_id, visibility) ON courses TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_public_showcase(p_limit integer)
            RETURNS TABLE (slug text, type text, name text, tagline text, primary_color text, courses bigint)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT t.slug::text, t.type::text, t.name::text, a.tagline::text, a.primary_color::text,
                    (SELECT count(*) FROM courses c WHERE c.tenant_id = t.id AND c.deleted_at IS NULL
                        AND c.status = 'published' AND c.visibility = 'public') AS courses
                FROM tenants t JOIN academy_settings a ON a.tenant_id = t.id
                WHERE a.show_in_showcase AND t.status IN ('trial', 'active', 'past_due')
                ORDER BY courses DESC, t.created_at
                LIMIT least(greatest(p_limit, 1), 24)
            $$;
            ALTER FUNCTION m3een_public_showcase(integer) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_public_showcase(integer) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_public_showcase(integer) TO m3een_app;
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_public_showcase(integer)');
        DB::unprepared('REVOKE SELECT (tenant_id, tagline, primary_color, show_in_showcase) ON academy_settings FROM m3een_resolver');
        DB::unprepared('REVOKE SELECT (visibility) ON courses FROM m3een_resolver');
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn(['compare_price_minor', 'outcomes', 'requirements', 'audience']);
        });
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT IF EXISTS academy_settings_secondary_color_check');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn(['secondary_color', 'hero_image_file_id', 'footer_about', 'show_in_showcase']);
        });
    }
};
