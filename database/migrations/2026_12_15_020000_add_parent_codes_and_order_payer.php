<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parents (Phase 1, Egypt-market readiness).
 *
 * - guardian_invites: a student makes a one-time code and gives it to a
 *   parent, who enters it to link themselves. Only the SHA-256 hash of the
 *   code is stored. Giving the code is the student's consent, so the link
 *   it makes is verified.
 * - orders.payer_membership_id: who paid, when it is not the student (a
 *   parent buying for a child). The order and the enrollment stay the
 *   student's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardian_invites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_membership_id');
            $table->char('code_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->uuid('used_by')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code_hash']);
            $table->index(['tenant_id', 'student_membership_id']);
        });
        Rls::tenantForeignKey('guardian_invites', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('guardian_invites', 'used_by', 'memberships', 'SET NULL (used_by)');
        Rls::protectTenantTable('guardian_invites');

        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('payer_membership_id')->nullable();
            $table->index(['tenant_id', 'payer_membership_id']);
        });
        Rls::tenantForeignKey('orders', 'payer_membership_id', 'memberships', 'SET NULL (payer_membership_id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payer_membership_id_tenant_fk');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'payer_membership_id']);
            $table->dropColumn('payer_membership_id');
        });
        Schema::dropIfExists('guardian_invites');
    }
};
