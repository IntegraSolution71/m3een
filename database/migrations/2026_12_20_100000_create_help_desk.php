<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The academy's help desk (Phase 2): messages sent from the academy's
 * contact form, by visitors or signed-in people, answered by the
 * academy's staff. Not M3een support (support_tickets is academy to M3een).
 *
 * - help_requests: one conversation. Visitors open theirs with a private
 *   link (only its hash is kept); members also see theirs under /help.
 *   status: open (waiting for staff), answered (waiting for the person),
 *   closed.
 * - help_request_messages: the conversation; internal notes are staff only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('reference', 12);
            $table->uuid('membership_id')->nullable();
            $table->string('name', 120);
            $table->string('email', 254);
            $table->string('phone', 40)->nullable();
            $table->string('category', 20);
            $table->string('subject', 200);
            $table->string('status', 12)->default('open');
            $table->uuid('assigned_to')->nullable();
            $table->string('token_hashes', 330); // up to five sha256 hashes, space separated
            $table->timestamp('last_message_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'reference']);
            $table->index(['tenant_id', 'status', 'last_message_at']);
            $table->index(['tenant_id', 'membership_id']);
        });
        DB::statement("ALTER TABLE help_requests ADD CONSTRAINT help_requests_status_check CHECK (status IN ('open', 'answered', 'closed'))");
        DB::statement("ALTER TABLE help_requests ADD CONSTRAINT help_requests_category_check CHECK (category IN ('enrollment', 'payment', 'technical', 'other'))");
        Rls::tenantForeignKey('help_requests', 'membership_id', 'memberships', 'SET NULL (membership_id)');
        Rls::tenantForeignKey('help_requests', 'assigned_to', 'memberships', 'SET NULL (assigned_to)');
        Rls::protectTenantTable('help_requests');

        Schema::create('help_request_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('help_request_id');
            $table->uuid('author_membership_id')->nullable();
            $table->boolean('by_staff')->default(false);
            $table->boolean('internal')->default(false);
            $table->text('body');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'help_request_id', 'created_at']);
        });
        DB::statement('ALTER TABLE help_request_messages ADD CONSTRAINT help_request_messages_internal_check CHECK (NOT internal OR by_staff)');
        Rls::tenantForeignKey('help_request_messages', 'help_request_id', 'help_requests', 'CASCADE');
        Rls::tenantForeignKey('help_request_messages', 'author_membership_id', 'memberships', 'SET NULL (author_membership_id)');
        Rls::protectTenantTable('help_request_messages');
    }

    public function down(): void
    {
        Schema::dropIfExists('help_request_messages');
        Schema::dropIfExists('help_requests');
    }
};
