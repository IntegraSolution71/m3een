<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exam review tools (Phase 2).
 *
 * - assessment_extra_attempts: staff give one student one more attempt at
 *   an exam (for example after a power cut). Each row adds one attempt to
 *   the exam's limit for that student.
 * - assessment_questions.award_full_marks: after a faulty question, staff
 *   give every student full marks for it in this exam (regrade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessment_extra_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('assessment_id');
            $table->uuid('student_membership_id');
            $table->uuid('granted_by')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'assessment_id', 'student_membership_id']);
        });
        Rls::tenantForeignKey('assessment_extra_attempts', 'assessment_id', 'assessments', 'CASCADE');
        Rls::tenantForeignKey('assessment_extra_attempts', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('assessment_extra_attempts', 'granted_by', 'memberships', 'SET NULL (granted_by)');
        Rls::protectTenantTable('assessment_extra_attempts');

        Schema::table('assessment_questions', function (Blueprint $table) {
            $table->boolean('award_full_marks')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('assessment_questions', fn (Blueprint $table) => $table->dropColumn('award_full_marks'));
        Schema::dropIfExists('assessment_extra_attempts');
    }
};
