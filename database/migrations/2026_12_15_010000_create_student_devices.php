<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Device limit (Phase 1, Egypt-market readiness): an academy can cap how
 * many devices (browsers) each student may use for its lessons, so one
 * paid account is not shared by a whole class.
 *
 * - academy_settings.device_limit: null = no limit, otherwise 1 to 10.
 * - student_devices: the devices a student has used. A device is a random
 *   token in a long-lived cookie; only its SHA-256 hash is stored. Staff
 *   remove a device to free its place (removed_at), and the row stays for
 *   the audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->smallInteger('device_limit')->nullable();
        });
        DB::statement('ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_device_limit_check CHECK (device_limit IS NULL OR device_limit BETWEEN 1 AND 10)');

        Schema::create('student_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('membership_id');
            $table->char('token_hash', 64);
            // "Chrome on Android": for people, not for matching.
            $table->string('label', 120);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('removed_at')->nullable();
            $table->uuid('removed_by')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'membership_id']);
        });
        DB::statement('CREATE UNIQUE INDEX student_devices_one_active ON student_devices (tenant_id, membership_id, token_hash) WHERE removed_at IS NULL');
        Rls::tenantForeignKey('student_devices', 'membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('student_devices', 'removed_by', 'memberships', 'SET NULL (removed_by)');
        Rls::protectTenantTable('student_devices');
    }

    public function down(): void
    {
        Schema::dropIfExists('student_devices');
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT academy_settings_device_limit_check');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn('device_limit');
        });
    }
};
