<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher earnings share (Phase 2): the percentage of a course's net sales
 * the academy owes a teacher on that course. Used for the earnings report
 * only; M3een moves no money (students pay the academy's own gateway).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_instructors', function (Blueprint $table) {
            $table->decimal('revenue_share_percent', 5, 2)->nullable();
        });
        DB::statement('ALTER TABLE course_instructors ADD CONSTRAINT course_instructors_share_check CHECK (revenue_share_percent IS NULL OR (revenue_share_percent > 0 AND revenue_share_percent <= 100))');
    }

    public function down(): void
    {
        Schema::table('course_instructors', function (Blueprint $table) {
            $table->dropColumn('revenue_share_percent');
        });
    }
};
