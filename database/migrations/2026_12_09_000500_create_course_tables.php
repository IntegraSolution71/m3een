<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4, part 1: the course catalogue and learning. Categories, subjects,
 * courses, instructors, sections, lessons, lesson resources, prerequisites,
 * video assets (Bunny Stream), enrollments and lesson progress.
 *
 * Every table carries tenant_id with forced row-level security, and every
 * reference to another tenant-owned row is a composite (tenant_id, id)
 * foreign key, so a row in one academy can never point into another.
 */
return new class extends Migration
{
    public function up(): void
    {
        // New file purposes for course material.
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource'))");

        foreach (['course_categories', 'subjects'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
                if ($name === 'course_categories') {
                    $table->uuid('parent_id')->nullable();
                }
                $table->string('name', 120);
                $table->string('slug', 80);
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['tenant_id', 'id']);
                $table->unique(['tenant_id', 'slug']);
            });

            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_slug_check CHECK (slug ~ '^[^\\s/?#]+$')");
            Rls::protectTenantTable($name);
        }
        Rls::tenantForeignKey('course_categories', 'parent_id', 'course_categories', 'SET NULL (parent_id)');

        Schema::create('media_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('kind', 16)->default('video');
            $table->string('provider', 16);
            $table->string('provider_library_id', 64)->nullable();
            $table->string('provider_asset_id', 64);
            $table->string('title', 200);
            $table->string('status', 16)->default('uploading');
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->uuid('uploaded_by')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['provider', 'provider_asset_id']);
        });
        DB::statement("ALTER TABLE media_assets ADD CONSTRAINT media_assets_kind_check CHECK (kind IN ('video'))");
        DB::statement("ALTER TABLE media_assets ADD CONSTRAINT media_assets_status_check CHECK (status IN ('uploading', 'processing', 'ready', 'failed'))");
        Rls::protectTenantTable('media_assets');

        Schema::create('courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 120);
            $table->string('title', 200);
            $table->string('subtitle', 300)->nullable();
            $table->text('description')->nullable();
            $table->uuid('cover_file_id')->nullable();
            $table->uuid('category_id')->nullable();
            $table->uuid('subject_id')->nullable();
            $table->uuid('branch_id')->nullable();
            $table->uuid('department_id')->nullable();
            $table->uuid('owner_membership_id')->nullable();
            $table->string('level', 16)->default('all');
            $table->string('language', 5)->default('ar');
            $table->string('status', 16)->default('draft');
            $table->string('visibility', 16)->default('public');
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->char('currency', 3)->default('EGP');
            $table->boolean('sequential')->default(false);
            $table->unsignedSmallInteger('access_days')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'slug']);
            $table->index(['tenant_id', 'status', 'visibility']);
        });
        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_slug_check CHECK (slug ~ '^[^\\s/?#]+$')");
        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_status_check CHECK (status IN ('draft', 'published', 'archived'))");
        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_visibility_check CHECK (visibility IN ('public', 'unlisted', 'private'))");
        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_level_check CHECK (level IN ('all', 'beginner', 'intermediate', 'advanced'))");
        DB::statement("ALTER TABLE courses ADD CONSTRAINT courses_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        Rls::protectTenantTable('courses');
        Rls::tenantForeignKey('courses', 'cover_file_id', 'files', 'SET NULL (cover_file_id)');
        Rls::tenantForeignKey('courses', 'category_id', 'course_categories', 'SET NULL (category_id)');
        Rls::tenantForeignKey('courses', 'subject_id', 'subjects', 'SET NULL (subject_id)');
        Rls::tenantForeignKey('courses', 'branch_id', 'branches', 'SET NULL (branch_id)');
        Rls::tenantForeignKey('courses', 'department_id', 'departments', 'SET NULL (department_id)');
        Rls::tenantForeignKey('courses', 'owner_membership_id', 'memberships', 'SET NULL (owner_membership_id)');

        Schema::create('course_instructors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->uuid('membership_id');
            $table->string('role', 16)->default('lead');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'membership_id']);
        });
        DB::statement("ALTER TABLE course_instructors ADD CONSTRAINT course_instructors_role_check CHECK (role IN ('lead', 'assistant'))");
        Rls::protectTenantTable('course_instructors');
        Rls::tenantForeignKey('course_instructors', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('course_instructors', 'membership_id', 'memberships', 'CASCADE');

        Schema::create('course_sections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->string('title', 200);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'id']);
        });
        Rls::protectTenantTable('course_sections');
        Rls::tenantForeignKey('course_sections', 'course_id', 'courses', 'CASCADE');

        Schema::create('lessons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->uuid('section_id');
            $table->string('title', 200);
            $table->string('type', 16);
            $table->text('body')->nullable();
            $table->uuid('media_asset_id')->nullable();
            $table->uuid('file_id')->nullable();
            $table->integer('position')->default(0);
            $table->boolean('is_preview')->default(false);
            $table->unsignedSmallInteger('drip_after_days')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'id']);
        });
        // The type list already names what later parts of phase 4 add
        // (live sessions and quizzes), so the check does not change then.
        DB::statement("ALTER TABLE lessons ADD CONSTRAINT lessons_type_check CHECK (type IN ('video', 'text', 'file', 'live', 'quiz'))");
        DB::statement("ALTER TABLE lessons ADD CONSTRAINT lessons_status_check CHECK (status IN ('draft', 'published'))");
        Rls::protectTenantTable('lessons');
        Rls::tenantForeignKey('lessons', 'course_id', 'courses', 'CASCADE');
        // A lesson's section must belong to the same course.
        DB::statement('ALTER TABLE lessons ADD CONSTRAINT lessons_section_same_course_fk FOREIGN KEY (tenant_id, course_id, section_id) REFERENCES course_sections (tenant_id, course_id, id) ON DELETE CASCADE');
        Rls::tenantForeignKey('lessons', 'media_asset_id', 'media_assets', 'SET NULL (media_asset_id)');
        Rls::tenantForeignKey('lessons', 'file_id', 'files', 'SET NULL (file_id)');

        Schema::create('lesson_resources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('lesson_id');
            $table->uuid('file_id');
            $table->string('title', 200);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        Rls::protectTenantTable('lesson_resources');
        Rls::tenantForeignKey('lesson_resources', 'lesson_id', 'lessons', 'CASCADE');
        Rls::tenantForeignKey('lesson_resources', 'file_id', 'files', 'CASCADE');

        Schema::create('course_prerequisites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->uuid('required_course_id');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'required_course_id']);
        });
        DB::statement('ALTER TABLE course_prerequisites ADD CONSTRAINT course_prerequisites_not_self CHECK (course_id <> required_course_id)');
        Rls::protectTenantTable('course_prerequisites');
        Rls::tenantForeignKey('course_prerequisites', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('course_prerequisites', 'required_course_id', 'courses', 'CASCADE');

        Schema::create('enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('student_membership_id');
            $table->uuid('course_id');
            $table->string('source', 16);
            // Filled by phase 5 (payments); no key until the orders table exists.
            $table->uuid('order_id')->nullable();
            $table->uuid('enrolled_by')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('progress_percent')->default(0);
            $table->uuid('last_lesson_id')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'student_membership_id', 'course_id']);
            $table->index(['tenant_id', 'course_id', 'status']);
        });
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_source_check CHECK (source IN ('manual', 'free', 'order'))");
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_status_check CHECK (status IN ('active', 'completed', 'expired', 'revoked'))");
        DB::statement('ALTER TABLE enrollments ADD CONSTRAINT enrollments_progress_check CHECK (progress_percent BETWEEN 0 AND 100)');
        Rls::protectTenantTable('enrollments');
        Rls::tenantForeignKey('enrollments', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('enrollments', 'course_id', 'courses', 'RESTRICT');
        Rls::tenantForeignKey('enrollments', 'enrolled_by', 'memberships', 'SET NULL (enrolled_by)');
        Rls::tenantForeignKey('enrollments', 'last_lesson_id', 'lessons', 'SET NULL (last_lesson_id)');

        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('enrollment_id');
            $table->uuid('lesson_id');
            $table->string('status', 16)->default('started');
            $table->unsignedInteger('seconds_watched')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'enrollment_id', 'lesson_id']);
        });
        DB::statement("ALTER TABLE lesson_progress ADD CONSTRAINT lesson_progress_status_check CHECK (status IN ('started', 'completed'))");
        Rls::protectTenantTable('lesson_progress');
        Rls::tenantForeignKey('lesson_progress', 'enrollment_id', 'enrollments', 'CASCADE');
        Rls::tenantForeignKey('lesson_progress', 'lesson_id', 'lessons', 'CASCADE');

        DB::unprepared(<<<'SQL'
            -- A video provider's webhook names only its own asset id. This
            -- returns the academy and asset it belongs to, and nothing else;
            -- the update itself then runs inside that academy's scope.
            -- The resolver role may read only the columns it needs.
            GRANT SELECT (tenant_id, id, provider, provider_asset_id) ON media_assets TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_media_asset_owner(p_provider text, p_asset_id text)
            RETURNS TABLE (tenant_id uuid, media_asset_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT m.tenant_id, m.id FROM media_assets m
                WHERE m.provider = p_provider AND m.provider_asset_id = p_asset_id
                LIMIT 1
            $$;
            ALTER FUNCTION m3een_media_asset_owner(text, text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_media_asset_owner(text, text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_media_asset_owner(text, text) TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_media_asset_owner(text, text)');

        foreach (['lesson_progress', 'enrollments', 'course_prerequisites', 'lesson_resources', 'lessons', 'course_sections', 'course_instructors', 'courses', 'media_assets', 'subjects', 'course_categories'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image'))");
    }
};
