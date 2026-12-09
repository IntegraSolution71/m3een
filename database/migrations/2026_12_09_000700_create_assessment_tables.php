<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Phase 4, part 3: question banks, questions and their options, exams
| (quizzes, exams and assignments), the questions of each exam, attempts,
| and the answers of each attempt.
|
| Every table is a tenant table with forced row-level security, and every
| reference to another tenant table is a composite (tenant_id, id) key.
| Banks, questions and exams belong to one course; the keys make sure a
| question and the exam that uses it are in the same course.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource', 'teacher_photo', 'answer_file'))");

        Schema::create('question_banks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'id']);
        });
        Rls::protectTenantTable('question_banks');
        Rls::tenantForeignKey('question_banks', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('question_banks', 'created_by', 'memberships', 'SET NULL (created_by)');

        Schema::create('questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->uuid('bank_id');
            $table->string('type', 16);
            $table->text('body');
            // Shown with the results, once they are released.
            $table->text('explanation')->nullable();
            $table->decimal('points', 6, 2)->default(1);
            // Short answers: the accepted spellings, compared after
            // normalising case, spaces and Arabic letter forms.
            $table->jsonb('accepted_answers')->nullable();
            $table->integer('position')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'id']);
        });
        DB::statement("ALTER TABLE questions ADD CONSTRAINT questions_type_check CHECK (type IN ('single', 'multiple', 'true_false', 'short', 'essay', 'file'))");
        DB::statement('ALTER TABLE questions ADD CONSTRAINT questions_points_check CHECK (points > 0)');
        Rls::protectTenantTable('questions');
        // A question's bank must be a bank of the same course.
        DB::statement('ALTER TABLE questions ADD CONSTRAINT questions_bank_same_course_fk FOREIGN KEY (tenant_id, course_id, bank_id) REFERENCES question_banks (tenant_id, course_id, id) ON DELETE CASCADE');
        Rls::tenantForeignKey('questions', 'course_id', 'courses', 'CASCADE');

        Schema::create('question_options', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('question_id');
            $table->text('text');
            $table->boolean('is_correct')->default(false);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'question_id', 'id']);
        });
        Rls::protectTenantTable('question_options');
        Rls::tenantForeignKey('question_options', 'question_id', 'questions', 'CASCADE');

        Schema::create('assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            // A quiz lesson in the course that opens this exam.
            $table->uuid('lesson_id')->nullable();
            $table->string('title', 200);
            $table->text('instructions')->nullable();
            $table->string('type', 16)->default('quiz');
            $table->string('status', 16)->default('draft');
            $table->unsignedSmallInteger('time_limit_minutes')->nullable();
            // Null: as many attempts as the student likes.
            $table->unsignedSmallInteger('attempts_allowed')->nullable()->default(1);
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
            $table->unsignedSmallInteger('pass_percent')->nullable();
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            // immediate: a student sees the score once grading is done;
            // manual: only after staff release the results.
            $table->string('results_release', 16)->default('immediate');
            $table->boolean('show_answers')->default(false);
            $table->timestamp('results_published_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'id']);
        });
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_type_check CHECK (type IN ('quiz', 'exam', 'assignment'))");
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_status_check CHECK (status IN ('draft', 'published', 'closed'))");
        DB::statement("ALTER TABLE assessments ADD CONSTRAINT assessments_release_check CHECK (results_release IN ('immediate', 'manual'))");
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_pass_check CHECK (pass_percent IS NULL OR pass_percent BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_window_check CHECK (opens_at IS NULL OR closes_at IS NULL OR closes_at > opens_at)');
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_attempts_check CHECK (attempts_allowed IS NULL OR attempts_allowed > 0)');
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_time_check CHECK (time_limit_minutes IS NULL OR time_limit_minutes > 0)');
        // One exam per quiz lesson.
        DB::statement('CREATE UNIQUE INDEX assessments_one_per_lesson ON assessments (tenant_id, lesson_id) WHERE lesson_id IS NOT NULL AND deleted_at IS NULL');
        Rls::protectTenantTable('assessments');
        Rls::tenantForeignKey('assessments', 'course_id', 'courses', 'CASCADE');
        // The quiz lesson must be a lesson of the same course.
        DB::statement('ALTER TABLE assessments ADD CONSTRAINT assessments_lesson_same_course_fk FOREIGN KEY (tenant_id, course_id, lesson_id) REFERENCES lessons (tenant_id, course_id, id) ON DELETE SET NULL (lesson_id)');
        Rls::tenantForeignKey('assessments', 'created_by', 'memberships', 'SET NULL (created_by)');

        Schema::create('assessment_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('course_id');
            $table->uuid('assessment_id');
            $table->uuid('question_id');
            $table->integer('position')->default(0);
            // Overrides the question's own points in this exam.
            $table->decimal('points', 6, 2)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'assessment_id', 'question_id']);
        });
        DB::statement('ALTER TABLE assessment_questions ADD CONSTRAINT assessment_questions_points_check CHECK (points IS NULL OR points > 0)');
        Rls::protectTenantTable('assessment_questions');
        DB::statement('ALTER TABLE assessment_questions ADD CONSTRAINT assessment_questions_assessment_fk FOREIGN KEY (tenant_id, course_id, assessment_id) REFERENCES assessments (tenant_id, course_id, id) ON DELETE CASCADE');
        DB::statement('ALTER TABLE assessment_questions ADD CONSTRAINT assessment_questions_question_fk FOREIGN KEY (tenant_id, course_id, question_id) REFERENCES questions (tenant_id, course_id, id) ON DELETE RESTRICT');

        Schema::create('attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('assessment_id');
            $table->uuid('student_membership_id');
            $table->unsignedSmallInteger('number');
            $table->string('status', 16)->default('in_progress');
            $table->timestamp('started_at');
            // When the time limit or the closing time ends the attempt.
            $table->timestamp('deadline_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            // Ended by the clock rather than by the student.
            $table->boolean('auto_submitted')->default(false);
            // The order the student saw: question ids, each with its option ids.
            $table->jsonb('layout');
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('max_score', 8, 2)->default(0);
            $table->boolean('passed')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->uuid('graded_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'assessment_id', 'student_membership_id', 'number']);
            $table->index(['tenant_id', 'student_membership_id']);
        });
        DB::statement("ALTER TABLE attempts ADD CONSTRAINT attempts_status_check CHECK (status IN ('in_progress', 'submitted', 'graded'))");
        // At most one open attempt per student and exam.
        DB::statement("CREATE UNIQUE INDEX attempts_one_open ON attempts (tenant_id, assessment_id, student_membership_id) WHERE status = 'in_progress'");
        Rls::protectTenantTable('attempts');
        Rls::tenantForeignKey('attempts', 'assessment_id', 'assessments', 'CASCADE');
        Rls::tenantForeignKey('attempts', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('attempts', 'graded_by', 'memberships', 'SET NULL (graded_by)');

        Schema::create('attempt_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('attempt_id');
            $table->uuid('question_id');
            // Chosen option ids, or the written text.
            $table->jsonb('selected_option_ids')->nullable();
            $table->text('text')->nullable();
            $table->uuid('file_id')->nullable();
            // The question's points in this exam when the attempt started.
            $table->decimal('points', 6, 2);
            $table->decimal('auto_score', 6, 2)->nullable();
            $table->decimal('manual_score', 6, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->uuid('graded_by')->nullable();
            $table->timestamp('graded_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'attempt_id', 'question_id']);
        });
        DB::statement('ALTER TABLE attempt_answers ADD CONSTRAINT attempt_answers_score_check CHECK ((auto_score IS NULL OR auto_score BETWEEN 0 AND points) AND (manual_score IS NULL OR manual_score BETWEEN 0 AND points))');
        Rls::protectTenantTable('attempt_answers');
        Rls::tenantForeignKey('attempt_answers', 'attempt_id', 'attempts', 'CASCADE');
        Rls::tenantForeignKey('attempt_answers', 'question_id', 'questions', 'RESTRICT');
        Rls::tenantForeignKey('attempt_answers', 'file_id', 'files', 'SET NULL (file_id)');
        Rls::tenantForeignKey('attempt_answers', 'graded_by', 'memberships', 'SET NULL (graded_by)');
    }

    public function down(): void
    {
        foreach (['attempt_answers', 'attempts', 'assessment_questions', 'assessments', 'question_options', 'questions', 'question_banks'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource', 'teacher_photo'))");
    }
};
