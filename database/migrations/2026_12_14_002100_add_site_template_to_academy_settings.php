<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ready-made website templates: which design the academy's public site
 * uses. Templates are built into M3een (config m3een.site_templates); the
 * academy only stores the key. Existing academies keep the classic design.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->string('site_template', 20)->default('classic');
        });
        DB::statement("ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_site_template_check CHECK (site_template IN ('classic', 'bold', 'minimal', 'school', 'creator'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT IF EXISTS academy_settings_site_template_check');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn('site_template');
        });
    }
};
