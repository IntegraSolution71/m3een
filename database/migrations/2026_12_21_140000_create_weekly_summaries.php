<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 step 8: the weekly AI summary for parents.
 *
 * - academy_settings.ai_parent_summaries: off by default; the academy turns
 *   it on (it uses AI credits every week).
 * - weekly_summaries: one short text per student per week, shown to the
 *   student's verified parents. The facts it was written from are not kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->boolean('ai_parent_summaries')->default(false);
        });

        Schema::create('weekly_summaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('student_membership_id');
            $table->date('week_start');
            $table->text('summary');
            $table->timestamp('created_at');

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'student_membership_id', 'week_start']);
        });
        Rls::protectTenantTable('weekly_summaries');
        Rls::tenantForeignKey('weekly_summaries', 'student_membership_id', 'memberships', 'CASCADE');
    }

    public function down(): void
    {
        Schema::dropIfExists('weekly_summaries');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn('ai_parent_summaries');
        });
    }
};
