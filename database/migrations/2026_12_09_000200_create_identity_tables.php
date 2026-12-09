<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Platform catalog of permission keys, shared by academy and platform roles.
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->string('realm', 16);
            $table->string('module', 32);
            $table->jsonb('description');
            $table->timestamps();
        });
        DB::statement("ALTER TABLE permissions ADD CONSTRAINT permissions_realm_check CHECK (realm IN ('academy', 'platform'))");

        Schema::create('platform_staff', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('role', 16);
            $table->boolean('mfa_enforced')->default(true);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE platform_staff ADD CONSTRAINT platform_staff_role_check CHECK (role IN ('super_admin', 'finance', 'support'))");

        // Reference data is written by deployments only.
        DB::statement('REVOKE INSERT, UPDATE, DELETE ON permissions, platform_staff FROM m3een_app');
        // Academies are suspended or cancelled, never deleted by the app.
        DB::statement('REVOKE DELETE ON tenants FROM m3een_app');

        Schema::create('memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('active');
            $table->uuid('invited_by')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->unique(['tenant_id', 'id']);
            $table->index('user_id');
        });
        DB::statement("ALTER TABLE memberships ADD CONSTRAINT memberships_status_check CHECK (status IN ('invited', 'active', 'suspended'))");
        Rls::tenantForeignKey('memberships', 'invited_by', 'memberships', 'SET NULL (invited_by)');
        Rls::protectTenantTable('memberships');
        // A signed-in person may list their own memberships across academies
        // (the "my academies" page). Read only, own rows only.
        DB::statement(sprintf(
            'CREATE POLICY membership_self ON memberships FOR SELECT USING (user_id = %s)',
            Rls::CURRENT_USER,
        ));

        // A tenant row is visible to its own scope, and to members of it.
        Rls::enable('tenants');
        DB::statement(sprintf(
            'CREATE POLICY tenant_self ON tenants USING (id = %1$s) WITH CHECK (id = %1$s)',
            Rls::CURRENT_TENANT,
        ));
        DB::statement(sprintf(
            'CREATE POLICY tenant_member ON tenants FOR SELECT USING (id IN (SELECT m.tenant_id FROM memberships m WHERE m.user_id = %s))',
            Rls::CURRENT_USER,
        ));

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('key', 64);
            $table->jsonb('name');
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
            $table->unique(['tenant_id', 'id']);
        });
        Rls::protectTenantTable('roles');

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('role_id');
            $table->string('permission_key', 64);
            $table->string('scope', 16)->default('all');
            $table->timestamps();

            $table->foreign('permission_key')->references('key')->on('permissions')->cascadeOnUpdate();
            $table->unique(['tenant_id', 'role_id', 'permission_key']);
        });
        DB::statement("ALTER TABLE role_permissions ADD CONSTRAINT role_permissions_scope_check CHECK (scope IN ('all', 'branch', 'own', 'assigned', 'self', 'children'))");
        Rls::tenantForeignKey('role_permissions', 'role_id', 'roles', 'CASCADE');
        Rls::protectTenantTable('role_permissions');

        Schema::create('branches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->jsonb('name');
            $table->string('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->uuid('manager_membership_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
        });
        Rls::tenantForeignKey('branches', 'manager_membership_id', 'memberships', 'SET NULL (manager_membership_id)');
        Rls::protectTenantTable('branches');

        Schema::create('departments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('branch_id');
            $table->jsonb('name');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'id']);
        });
        Rls::tenantForeignKey('departments', 'branch_id', 'branches', 'CASCADE');
        Rls::protectTenantTable('departments');

        Schema::create('membership_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('membership_id');
            $table->uuid('role_id');
            $table->uuid('branch_id')->nullable();
            $table->uuid('department_id')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE membership_roles ADD CONSTRAINT membership_roles_unique UNIQUE NULLS NOT DISTINCT (tenant_id, membership_id, role_id, branch_id, department_id)');
        Rls::tenantForeignKey('membership_roles', 'membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('membership_roles', 'role_id', 'roles', 'CASCADE');
        Rls::tenantForeignKey('membership_roles', 'branch_id', 'branches', 'CASCADE');
        Rls::tenantForeignKey('membership_roles', 'department_id', 'departments', 'CASCADE');
        Rls::protectTenantTable('membership_roles');

        Schema::create('guardian_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('parent_membership_id');
            $table->uuid('student_membership_id');
            $table->string('relationship', 32)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'parent_membership_id', 'student_membership_id']);
        });
        Rls::tenantForeignKey('guardian_links', 'parent_membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('guardian_links', 'student_membership_id', 'memberships', 'CASCADE');
        Rls::protectTenantTable('guardian_links');

        // API tokens belong to one tenant; a token is only ever found on that
        // tenant's host because the lookup itself runs under row-level security.
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
        Rls::protectTenantTable('personal_access_tokens');
    }

    public function down(): void
    {
        foreach (['personal_access_tokens', 'guardian_links', 'membership_roles', 'departments', 'branches', 'role_permissions', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('DROP POLICY IF EXISTS tenant_member ON tenants');
        DB::statement('DROP POLICY IF EXISTS tenant_self ON tenants');
        DB::statement('ALTER TABLE tenants NO FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE tenants DISABLE ROW LEVEL SECURITY');
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('platform_staff');
        Schema::dropIfExists('permissions');
    }
};
