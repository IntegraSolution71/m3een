<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 step 2: weak-topic detection. Teachers tag bank questions with a
 * topic (free text, per course); results are then summed per topic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('topic', 80)->nullable();
            $table->index(['tenant_id', 'course_id', 'topic']);
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'course_id', 'topic']);
            $table->dropColumn('topic');
        });
    }
};
