<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lesson questions and answers (Phase 2).
 *
 * - lesson_questions: a student (or staff member) asks under a lesson; the
 *   course's students and staff see the lesson's questions.
 * - lesson_answers: replies by course staff or by the person who asked.
 *   A question counts as answered once staff reply (answered_at).
 * Staff can hide a question; hidden questions are shown only to staff.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('course_id');
            $table->uuid('lesson_id');
            $table->uuid('author_membership_id');
            $table->text('body');
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->uuid('hidden_by')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'lesson_id', 'created_at']);
            $table->index(['tenant_id', 'course_id', 'answered_at']);
        });
        Rls::tenantForeignKey('lesson_questions', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('lesson_questions', 'lesson_id', 'lessons', 'CASCADE');
        Rls::tenantForeignKey('lesson_questions', 'author_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('lesson_questions', 'hidden_by', 'memberships', 'SET NULL (hidden_by)');
        Rls::protectTenantTable('lesson_questions');

        Schema::create('lesson_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('question_id');
            $table->uuid('author_membership_id');
            $table->text('body');
            $table->boolean('by_staff')->default(false);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'question_id', 'created_at']);
        });
        Rls::tenantForeignKey('lesson_answers', 'question_id', 'lesson_questions', 'CASCADE');
        Rls::tenantForeignKey('lesson_answers', 'author_membership_id', 'memberships', 'CASCADE');
        Rls::protectTenantTable('lesson_answers');
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_answers');
        Schema::dropIfExists('lesson_questions');
    }
};
