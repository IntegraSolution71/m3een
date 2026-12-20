<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 step 13: a moving watermark with the student's name and e-mail
 * over lesson videos, to discourage screen recording. Off by default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->boolean('video_watermark')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn('video_watermark');
        });
    }
};
