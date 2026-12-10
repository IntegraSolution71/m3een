<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Phase 4, part 2: student and teacher profiles, course bundles,
| certificates, class groups, class sessions and attendance.
|
| Every table is a tenant table with forced row-level security, and every
| reference to another tenant table is a composite (tenant_id, id) key.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource', 'teacher_photo'))");

        Schema::create('student_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('membership_id');
            $table->string('phone', 32)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('grade', 80)->nullable();
            $table->string('school', 160)->nullable();
            // Staff-only notes; never shown to the student or parents.
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'membership_id']);
        });
        Rls::protectTenantTable('student_profiles');
        Rls::tenantForeignKey('student_profiles', 'membership_id', 'memberships', 'CASCADE');

        Schema::create('teacher_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('membership_id');
            $table->string('headline', 160)->nullable();
            $table->text('bio')->nullable();
            $table->string('specialties', 300)->nullable();
            $table->uuid('photo_file_id')->nullable();
            $table->boolean('is_public')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'membership_id']);
        });
        Rls::protectTenantTable('teacher_profiles');
        Rls::tenantForeignKey('teacher_profiles', 'membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('teacher_profiles', 'photo_file_id', 'files', 'SET NULL (photo_file_id)');

        Schema::create('bundles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 120);
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->char('currency', 3)->default('EGP');
            $table->string('status', 16)->default('draft');
            $table->unsignedSmallInteger('access_days')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'slug']);
        });
        DB::statement("ALTER TABLE bundles ADD CONSTRAINT bundles_slug_check CHECK (slug ~ '^[^\\s/?#]+$')");
        DB::statement("ALTER TABLE bundles ADD CONSTRAINT bundles_status_check CHECK (status IN ('draft', 'published', 'archived'))");
        DB::statement("ALTER TABLE bundles ADD CONSTRAINT bundles_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        Rls::protectTenantTable('bundles');

        Schema::create('bundle_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('bundle_id');
            $table->uuid('course_id');
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'bundle_id', 'course_id']);
        });
        Rls::protectTenantTable('bundle_items');
        Rls::tenantForeignKey('bundle_items', 'bundle_id', 'bundles', 'CASCADE');
        Rls::tenantForeignKey('bundle_items', 'course_id', 'courses', 'CASCADE');

        // A course enrollment that came with a bundle remembers it, so
        // ending the bundle ends only the access the bundle gave.
        Schema::table('enrollments', function (Blueprint $table) {
            $table->uuid('bundle_id')->nullable()->after('course_id');
            $table->index(['tenant_id', 'bundle_id']);
        });
        Rls::tenantForeignKey('enrollments', 'bundle_id', 'bundles', 'SET NULL (bundle_id)');

        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('heading', 160);
            $table->text('body');
            $table->string('signature_name', 120)->nullable();
            $table->string('signature_title', 120)->nullable();
            $table->string('accent_color', 7)->nullable();
            $table->string('locale', 5)->default('ar');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE certificate_templates ADD CONSTRAINT certificate_templates_color_check CHECK (accent_color IS NULL OR accent_color ~ '^#[0-9a-fA-F]{6}$')");
        DB::statement('CREATE UNIQUE INDEX certificate_templates_one_default ON certificate_templates (tenant_id) WHERE is_default');
        Rls::protectTenantTable('certificate_templates');

        Schema::table('courses', function (Blueprint $table) {
            $table->boolean('certificate_enabled')->default(false)->after('access_days');
            $table->uuid('certificate_template_id')->nullable()->after('certificate_enabled');
        });
        Rls::tenantForeignKey('courses', 'certificate_template_id', 'certificate_templates', 'SET NULL (certificate_template_id)');

        // Issued certificates keep a copy of the names they show, so a later
        // rename of the student or course does not change an issued one.
        Schema::create('certificates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('enrollment_id');
            $table->uuid('student_membership_id');
            $table->uuid('course_id');
            $table->uuid('template_id')->nullable();
            $table->string('serial', 24);
            $table->string('student_name', 200);
            $table->string('course_title', 200);
            $table->timestamp('issued_at');
            $table->uuid('issued_by')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 300)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'enrollment_id']);
            $table->unique(['tenant_id', 'serial']);
        });
        Rls::protectTenantTable('certificates');
        Rls::tenantForeignKey('certificates', 'enrollment_id', 'enrollments', 'RESTRICT');
        Rls::tenantForeignKey('certificates', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('certificates', 'course_id', 'courses', 'RESTRICT');
        Rls::tenantForeignKey('certificates', 'template_id', 'certificate_templates', 'SET NULL (template_id)');
        Rls::tenantForeignKey('certificates', 'issued_by', 'memberships', 'SET NULL (issued_by)');

        Schema::create('class_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 160);
            $table->uuid('course_id')->nullable();
            $table->uuid('branch_id')->nullable();
            $table->uuid('teacher_membership_id')->nullable();
            $table->string('location', 200)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
        });
        Rls::protectTenantTable('class_groups');
        Rls::tenantForeignKey('class_groups', 'course_id', 'courses', 'SET NULL (course_id)');
        Rls::tenantForeignKey('class_groups', 'branch_id', 'branches', 'SET NULL (branch_id)');
        Rls::tenantForeignKey('class_groups', 'teacher_membership_id', 'memberships', 'SET NULL (teacher_membership_id)');

        Schema::create('class_group_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('class_group_id');
            $table->uuid('student_membership_id');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'class_group_id', 'student_membership_id']);
        });
        Rls::protectTenantTable('class_group_members');
        Rls::tenantForeignKey('class_group_members', 'class_group_id', 'class_groups', 'CASCADE');
        Rls::tenantForeignKey('class_group_members', 'student_membership_id', 'memberships', 'CASCADE');

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('class_group_id');
            $table->uuid('teacher_membership_id')->nullable();
            $table->string('title', 200)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('location', 200)->nullable();
            // Filled by the Zoom integration (phase 4, part 4).
            $table->uuid('live_session_id')->nullable();
            $table->string('status', 16)->default('scheduled');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'class_group_id', 'id']);
            $table->index(['tenant_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE class_sessions ADD CONSTRAINT class_sessions_time_check CHECK (ends_at > starts_at)');
        DB::statement("ALTER TABLE class_sessions ADD CONSTRAINT class_sessions_status_check CHECK (status IN ('scheduled', 'cancelled'))");
        Rls::protectTenantTable('class_sessions');
        Rls::tenantForeignKey('class_sessions', 'class_group_id', 'class_groups', 'CASCADE');
        Rls::tenantForeignKey('class_sessions', 'teacher_membership_id', 'memberships', 'SET NULL (teacher_membership_id)');

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('class_session_id');
            $table->uuid('student_membership_id');
            $table->string('status', 16);
            $table->string('source', 16)->default('manual');
            $table->string('note', 300)->nullable();
            $table->uuid('marked_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'class_session_id', 'student_membership_id']);
            $table->index(['tenant_id', 'student_membership_id']);
        });
        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_status_check CHECK (status IN ('present', 'late', 'absent', 'excused'))");
        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_source_check CHECK (source IN ('manual', 'zoom'))");
        Rls::protectTenantTable('attendance_records');
        Rls::tenantForeignKey('attendance_records', 'class_session_id', 'class_sessions', 'CASCADE');
        Rls::tenantForeignKey('attendance_records', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('attendance_records', 'marked_by', 'memberships', 'SET NULL (marked_by)');
    }

    public function down(): void
    {
        foreach (['attendance_records', 'class_sessions', 'class_group_members', 'class_groups', 'certificates'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('ALTER TABLE courses DROP CONSTRAINT IF EXISTS courses_certificate_template_id_tenant_fk');
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn(['certificate_enabled', 'certificate_template_id']));
        Schema::dropIfExists('certificate_templates');

        DB::statement('ALTER TABLE enrollments DROP CONSTRAINT IF EXISTS enrollments_bundle_id_tenant_fk');
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropColumn('bundle_id'));

        foreach (['bundle_items', 'bundles', 'teacher_profiles', 'student_profiles'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource'))");
    }
};
