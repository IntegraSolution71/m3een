<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual transfers (Phase 1, Egypt-market readiness): a student pays the
 * academy by InstaPay, a mobile wallet (Vodafone Cash and similar) or a
 * bank transfer, uploads a photo of the receipt, and academy staff approve
 * or reject it. Approval records the payment through the same path as a
 * gateway (PaymentRecorder), so the ledger, enrollment and reports stay one.
 *
 * - payment_gateway_accounts.provider gains "manual": the academy's
 *   transfer details live in the same encrypted credentials column.
 * - payment_transactions.confirmed_by gains "staff": who confirmed it.
 * - files.purpose gains "payment_receipt".
 * - payment_receipts: one row per uploaded receipt; at most one waiting
 *   for review per order.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE payment_gateway_accounts DROP CONSTRAINT payment_gateway_accounts_provider_check');
        DB::statement("ALTER TABLE payment_gateway_accounts ADD CONSTRAINT payment_gateway_accounts_provider_check CHECK (provider IN ('paymob', 'fawry', 'stripe', 'paypal', 'manual'))");

        DB::statement('ALTER TABLE payment_transactions DROP CONSTRAINT payment_transactions_confirmed_check');
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_confirmed_check CHECK (confirmed_by IN ('webhook', 'query', 'api', 'staff'))");

        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource', 'teacher_photo', 'answer_file', 'payment_receipt'))");

        Schema::create('payment_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('order_id');
            $table->uuid('file_id')->nullable();
            // instapay, wallet, bank, other
            $table->string('method', 16);
            // What the student typed to help staff find the transfer: the
            // sending number, InstaPay address or bank reference.
            $table->string('sender_reference', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('submitted');
            $table->uuid('submitted_by')->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'order_id']);
        });
        DB::statement("ALTER TABLE payment_receipts ADD CONSTRAINT payment_receipts_method_check CHECK (method IN ('instapay', 'wallet', 'bank', 'other'))");
        DB::statement("ALTER TABLE payment_receipts ADD CONSTRAINT payment_receipts_status_check CHECK (status IN ('submitted', 'approved', 'rejected'))");
        DB::statement("ALTER TABLE payment_receipts ADD CONSTRAINT payment_receipts_rejection_check CHECK (status <> 'rejected' OR rejection_reason IS NOT NULL)");
        // Two clicks or two tabs never leave two receipts waiting for one order,
        // and an order is approved through one receipt only.
        DB::statement("CREATE UNIQUE INDEX payment_receipts_one_open ON payment_receipts (tenant_id, order_id) WHERE status = 'submitted'");
        DB::statement("CREATE UNIQUE INDEX payment_receipts_one_approved ON payment_receipts (tenant_id, order_id) WHERE status = 'approved'");
        Rls::tenantForeignKey('payment_receipts', 'order_id', 'orders', 'RESTRICT');
        Rls::tenantForeignKey('payment_receipts', 'file_id', 'files', 'SET NULL (file_id)');
        Rls::tenantForeignKey('payment_receipts', 'submitted_by', 'memberships', 'SET NULL (submitted_by)');
        Rls::tenantForeignKey('payment_receipts', 'reviewed_by', 'memberships', 'SET NULL (reviewed_by)');
        Rls::protectTenantTable('payment_receipts');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_receipts');

        DB::statement('ALTER TABLE files DROP CONSTRAINT files_purpose_check');
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_purpose_check CHECK (purpose IN ('logo', 'favicon', 'page_image', 'course_cover', 'lesson_file', 'lesson_resource', 'teacher_photo', 'answer_file'))");

        DB::statement('ALTER TABLE payment_transactions DROP CONSTRAINT payment_transactions_confirmed_check');
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_confirmed_check CHECK (confirmed_by IN ('webhook', 'query', 'api'))");

        DB::statement('ALTER TABLE payment_gateway_accounts DROP CONSTRAINT payment_gateway_accounts_provider_check');
        DB::statement("ALTER TABLE payment_gateway_accounts ADD CONSTRAINT payment_gateway_accounts_provider_check CHECK (provider IN ('paymob', 'fawry', 'stripe', 'paypal'))");
    }
};
