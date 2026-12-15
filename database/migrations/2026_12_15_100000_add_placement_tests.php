<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Placement tests (Phase 2). A placement test is an exam of type
 * "placement" built from a course's question bank, like any exam, but taken
 * by visitors from a public link. The score picks a band, and the band
 * lists the courses to suggest.
 *
 * - assessments.public_code: the code in the public link /placement/<code>.
 * - placement_bands: score bands, each from min_percent up to the next band.
 * - placement_band_courses: the courses a band suggests, in order.
 * - placement_results: one row per test taken. A visitor's result is kept
 *   in their session and attached to their account when they sign up.
 *   Answers are kept so staff can see what was chosen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE assessments DROP CONSTRAINT assessments_type_check');
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_type_check CHECK (type IN ('quiz', 'exam', 'assignment', 'placement'))");
        Schema::table('assessments', function (Blueprint $table) {
            $table->string('public_code', 16)->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX assessments_public_code_unique ON assessments (tenant_id, public_code) WHERE public_code IS NOT NULL');
        // A placement test is never a course's quiz lesson.
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_placement_no_lesson_check CHECK (type <> 'placement' OR lesson_id IS NULL)");

        Schema::create('placement_bands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->unsignedSmallInteger('min_percent');
            $table->string('label', 120);
            $table->text('message')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'assessment_id', 'min_percent']);
        });
        DB::statement('ALTER TABLE placement_bands ADD CONSTRAINT placement_bands_percent_check CHECK (min_percent BETWEEN 0 AND 100)');
        Rls::tenantForeignKey('placement_bands', 'assessment_id', 'assessments', 'CASCADE');
        Rls::protectTenantTable('placement_bands');

        Schema::create('placement_band_courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('band_id');
            $table->uuid('course_id');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'band_id', 'course_id']);
        });
        Rls::tenantForeignKey('placement_band_courses', 'band_id', 'placement_bands', 'CASCADE');
        Rls::tenantForeignKey('placement_band_courses', 'course_id', 'courses', 'CASCADE');
        Rls::protectTenantTable('placement_band_courses');

        Schema::create('placement_results', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('membership_id')->nullable();
            $table->uuid('band_id')->nullable();
            $table->decimal('score', 8, 2);
            $table->decimal('max_score', 8, 2);
            $table->unsignedSmallInteger('percent');
            // {question_id: {selected: [...], text: "..."}}
            $table->jsonb('answers');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'assessment_id', 'created_at']);
            $table->index(['tenant_id', 'membership_id']);
        });
        DB::statement('ALTER TABLE placement_results ADD CONSTRAINT placement_results_percent_check CHECK (percent BETWEEN 0 AND 100)');
        Rls::tenantForeignKey('placement_results', 'assessment_id', 'assessments', 'CASCADE');
        Rls::tenantForeignKey('placement_results', 'membership_id', 'memberships', 'SET NULL (membership_id)');
        Rls::tenantForeignKey('placement_results', 'band_id', 'placement_bands', 'SET NULL (band_id)');
        Rls::protectTenantTable('placement_results');
    }

    public function down(): void
    {
        Schema::dropIfExists('placement_results');
        Schema::dropIfExists('placement_band_courses');
        Schema::dropIfExists('placement_bands');
        DB::statement('ALTER TABLE assessments DROP CONSTRAINT assessments_placement_no_lesson_check');
        DB::statement('DROP INDEX assessments_public_code_unique');
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropColumn('public_code');
        });
        DB::statement("DELETE FROM assessments WHERE type = 'placement'");
        DB::statement('ALTER TABLE assessments DROP CONSTRAINT assessments_type_check');
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_type_check CHECK (type IN ('quiz', 'exam', 'assignment'))");
    }
};
