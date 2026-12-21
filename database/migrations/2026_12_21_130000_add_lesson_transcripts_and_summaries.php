<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 step 6: lesson transcripts and summaries.
 *
 * - transcript: the lesson video's words as plain text, from the video
 *   provider's automatic captions or typed by staff.
 * - transcript_status: requested (waiting for the provider), ready, failed.
 * - summary: key points written by AI from the text and transcript, edited
 *   by staff; students see it only once published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->text('transcript')->nullable();
            $table->string('transcript_status', 12)->nullable();
            $table->char('transcript_language', 2)->nullable();
            $table->timestamp('transcript_requested_at')->nullable();
            $table->text('summary')->nullable();
            $table->boolean('summary_published')->default(false);
            $table->timestamp('summary_updated_at')->nullable();
        });
        DB::statement("ALTER TABLE lessons ADD CONSTRAINT lessons_transcript_status_check CHECK (transcript_status IS NULL OR transcript_status IN ('requested', 'ready', 'failed'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE lessons DROP CONSTRAINT IF EXISTS lessons_transcript_status_check');
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn(['transcript', 'transcript_status', 'transcript_language', 'transcript_requested_at', 'summary', 'summary_published', 'summary_updated_at']);
        });
    }
};
