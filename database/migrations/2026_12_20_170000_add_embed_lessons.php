<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 step 14: "embed" lessons show content from an allowed outside
 * service (YouTube, Vimeo, Google Docs/Slides/Sheets/Forms/Drive,
 * Microsoft Forms, Canva, Genially) in the lesson page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->string('embed_url', 500)->nullable();
        });
        DB::statement('ALTER TABLE lessons DROP CONSTRAINT lessons_type_check');
        DB::statement("ALTER TABLE lessons ADD CONSTRAINT lessons_type_check CHECK (type IN ('video', 'text', 'file', 'live', 'quiz', 'embed'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM lessons WHERE type = 'embed'");
        DB::statement('ALTER TABLE lessons DROP CONSTRAINT lessons_type_check');
        DB::statement("ALTER TABLE lessons ADD CONSTRAINT lessons_type_check CHECK (type IN ('video', 'text', 'file', 'live', 'quiz'))");
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('embed_url');
        });
    }
};
