<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2: a course's promo video (a YouTube or Vimeo address, shown as an
 * embedded player on the course page) and the academy's announcement bar
 * (one line along the top of the site, with an optional link and end time).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('promo_video_url', 300)->nullable();
        });
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->string('announcement_text', 200)->nullable();
            $table->string('announcement_url', 500)->nullable();
            $table->timestamp('announcement_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn(['announcement_text', 'announcement_url', 'announcement_until']);
        });
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('promo_video_url');
        });
    }
};
