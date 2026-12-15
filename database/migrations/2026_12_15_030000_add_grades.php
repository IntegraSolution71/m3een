<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School grades (Phase 1, Egypt-market readiness). An academy for school
 * students lists the grades it teaches ("الصف الأول الثانوي", ...). Then
 * sign-up asks for the grade, each course can be marked for one grade,
 * and the catalogue opens on the student's grade.
 *
 * - academy_settings.grade_levels: the academy's grades, in order; empty
 *   means the feature is off.
 * - courses.grade: the grade a course is for; null means every grade.
 *   student_profiles.grade (since phase 4) holds the student's grade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->jsonb('grade_levels')->default(DB::raw("'[]'::jsonb"));
        });
        DB::statement("ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_grade_levels_check CHECK (jsonb_typeof(grade_levels) = 'array' AND jsonb_array_length(grade_levels) <= 30)");

        Schema::table('courses', function (Blueprint $table) {
            $table->string('grade', 80)->nullable();
            $table->index(['tenant_id', 'grade']);
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'grade']);
            $table->dropColumn('grade');
        });
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT academy_settings_grade_levels_check');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn('grade_levels');
        });
    }
};
