<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Course reviews and ratings (Phase 2).
 *
 * - course_reviews: one review per student and course, 1 to 5 stars with
 *   optional text. Only students enrolled in the course can write one.
 *   Staff can hide a review (with a reason); hidden reviews are left out of
 *   the average and the public list but are kept.
 * - academy_settings.reviews_enabled: the academy can turn reviews off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('course_id');
            $table->uuid('student_membership_id');
            $table->unsignedSmallInteger('rating');
            $table->text('body')->nullable();
            $table->timestamp('hidden_at')->nullable();
            $table->uuid('hidden_by')->nullable();
            $table->string('hidden_reason', 200)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'course_id', 'student_membership_id']);
            $table->index(['tenant_id', 'course_id', 'hidden_at']);
        });
        DB::statement('ALTER TABLE course_reviews ADD CONSTRAINT course_reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
        Rls::tenantForeignKey('course_reviews', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('course_reviews', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('course_reviews', 'hidden_by', 'memberships', 'SET NULL (hidden_by)');
        Rls::protectTenantTable('course_reviews');

        Schema::table('academy_settings', function (Blueprint $table) {
            $table->boolean('reviews_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn('reviews_enabled');
        });
        Schema::dropIfExists('course_reviews');
    }
};
