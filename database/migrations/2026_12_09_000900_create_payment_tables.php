<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Phase 5: academy-owned payments.
|
| Students pay the academy through the academy's own merchant account
| (Paymob, Fawry, Stripe, PayPal). Every table here belongs to one academy:
| tenant_id, forced row-level security, composite (tenant_id, id) keys.
|
| Nothing here is Bedaya's money. M3een's own subscription revenue (phase 6)
| lives in separate platform tables with a separate ledger.
|
| No card data is ever stored: checkout happens on the gateway's hosted
| page. Gateway credentials and webhook secrets are encrypted by the
| application before they reach the database.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('provider', 16);
            // test: the gateway's sandbox; live: real money.
            $table->string('mode', 8)->default('test');
            $table->string('status', 16)->default('pending');
            // Encrypted JSON: the provider's keys (see each gateway adapter).
            $table->text('credentials_enc');
            // Encrypted: the secret that signs the provider's webhooks.
            $table->text('webhook_secret_enc')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->string('label', 100)->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->uuid('connected_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'provider']);
        });
        DB::statement("ALTER TABLE payment_gateway_accounts ADD CONSTRAINT payment_gateway_accounts_provider_check CHECK (provider IN ('paymob', 'fawry', 'stripe', 'paypal'))");
        DB::statement("ALTER TABLE payment_gateway_accounts ADD CONSTRAINT payment_gateway_accounts_mode_check CHECK (mode IN ('test', 'live'))");
        DB::statement("ALTER TABLE payment_gateway_accounts ADD CONSTRAINT payment_gateway_accounts_status_check CHECK (status IN ('pending', 'active', 'failed'))");
        Rls::protectTenantTable('payment_gateway_accounts');
        Rls::tenantForeignKey('payment_gateway_accounts', 'connected_by', 'memberships', 'SET NULL (connected_by)');

        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Shown to the student and sent to the gateway as the merchant
            // reference; unique in the academy.
            $table->string('number', 20);
            $table->uuid('student_membership_id');
            // For branch-scoped staff: the branch of the course bought.
            $table->uuid('branch_id')->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->char('currency', 3);
            $table->uuid('gateway_account_id')->nullable();
            $table->string('provider', 16)->nullable();
            $table->string('mode', 8)->nullable();
            // The gateway's id for this checkout (intention, session, order).
            $table->string('gateway_ref', 120)->nullable();
            // A second gateway id when it has one (Paymob's order id).
            $table->string('gateway_order_ref', 120)->nullable();
            $table->text('checkout_url')->nullable();
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->unsignedBigInteger('refunded_minor')->default(0);
            // Optional platform commission, only where an agreement says so.
            $table->unsignedBigInteger('commission_minor')->default(0);
            $table->string('failure_reason', 300)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('fulfilled_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('locale', 5)->default('ar');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'student_membership_id']);
            $table->index(['tenant_id', 'status', 'created_at']);
        });
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('pending', 'paid', 'failed', 'cancelled', 'expired', 'refunded', 'partially_refunded'))");
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_check CHECK (total_minor = subtotal_minor - discount_minor AND total_minor > 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_refund_check CHECK (refunded_minor <= paid_minor)');
        DB::statement('CREATE UNIQUE INDEX orders_gateway_ref_unique ON orders (tenant_id, provider, gateway_ref) WHERE gateway_ref IS NOT NULL');
        Rls::protectTenantTable('orders');
        Rls::tenantForeignKey('orders', 'student_membership_id', 'memberships', 'RESTRICT');
        Rls::tenantForeignKey('orders', 'branch_id', 'branches', 'SET NULL (branch_id)');
        Rls::tenantForeignKey('orders', 'gateway_account_id', 'payment_gateway_accounts', 'SET NULL (gateway_account_id)');

        // The column has existed since phase 4; it now gets its key.
        Rls::tenantForeignKey('enrollments', 'order_id', 'orders', 'SET NULL (order_id)');

        Schema::create('order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('order_id');
            $table->string('item_type', 10);
            $table->uuid('course_id')->nullable();
            $table->uuid('bundle_id')->nullable();
            // A copy of the title and price at the time of purchase.
            $table->string('title', 200);
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedBigInteger('total_minor');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE order_items ADD CONSTRAINT order_items_type_check CHECK ((item_type = 'course' AND course_id IS NOT NULL AND bundle_id IS NULL) OR (item_type = 'bundle' AND bundle_id IS NOT NULL AND course_id IS NULL))");
        Rls::protectTenantTable('order_items');
        Rls::tenantForeignKey('order_items', 'order_id', 'orders', 'CASCADE');
        // A sold course or bundle cannot be deleted while it has orders.
        Rls::tenantForeignKey('order_items', 'course_id', 'courses', 'RESTRICT');
        Rls::tenantForeignKey('order_items', 'bundle_id', 'bundles', 'RESTRICT');

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('order_id');
            $table->uuid('gateway_account_id')->nullable();
            $table->uuid('refund_id')->nullable();
            $table->string('provider', 16);
            $table->string('type', 8);
            // The gateway's transaction id: one row per gateway transaction.
            $table->string('gateway_ref', 120);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('fee_minor')->nullable();
            $table->char('currency', 3);
            $table->string('status', 12);
            // How it was confirmed: webhook, query (server-side status call), api (refund response).
            $table->string('confirmed_by', 10);
            $table->string('payment_method', 40)->nullable();
            // The gateway's answer, with nothing secret or card-related.
            $table->jsonb('raw')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'provider', 'type', 'gateway_ref']);
        });
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_type_check CHECK (type IN ('charge', 'refund'))");
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_status_check CHECK (status IN ('succeeded', 'pending', 'failed'))");
        DB::statement("ALTER TABLE payment_transactions ADD CONSTRAINT payment_transactions_confirmed_check CHECK (confirmed_by IN ('webhook', 'query', 'api'))");
        Rls::protectTenantTable('payment_transactions');
        Rls::tenantForeignKey('payment_transactions', 'order_id', 'orders', 'RESTRICT');
        Rls::tenantForeignKey('payment_transactions', 'gateway_account_id', 'payment_gateway_accounts', 'SET NULL (gateway_account_id)');

        Schema::create('refunds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('order_id');
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reason', 500);
            $table->string('status', 12)->default('requested');
            // End the course access the order gave once the refund succeeds.
            $table->boolean('revoke_access')->default(true);
            $table->uuid('requested_by')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->string('gateway_ref', 120)->nullable();
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('requested', 'rejected', 'processing', 'succeeded', 'failed'))");
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_amount_check CHECK (amount_minor > 0)');
        // One open request per order at a time.
        DB::statement("CREATE UNIQUE INDEX refunds_one_open_per_order ON refunds (tenant_id, order_id) WHERE status IN ('requested', 'processing')");
        Rls::protectTenantTable('refunds');
        Rls::tenantForeignKey('refunds', 'order_id', 'orders', 'RESTRICT');
        Rls::tenantForeignKey('refunds', 'requested_by', 'memberships', 'SET NULL (requested_by)');
        Rls::tenantForeignKey('refunds', 'decided_by', 'memberships', 'SET NULL (decided_by)');
        Rls::tenantForeignKey('payment_transactions', 'refund_id', 'refunds', 'SET NULL (refund_id)');

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('gateway_account_id')->nullable();
            $table->string('provider', 16);
            // The gateway's event id; a repeated delivery is stored once.
            $table->string('event_id', 160);
            $table->string('event_type', 80)->nullable();
            $table->uuid('order_id')->nullable();
            // Only events whose signature was valid are stored.
            $table->jsonb('payload');
            $table->string('status', 12)->default('received');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'provider', 'event_id']);
        });
        DB::statement("ALTER TABLE payment_webhook_events ADD CONSTRAINT payment_webhook_events_status_check CHECK (status IN ('received', 'processed', 'ignored', 'failed'))");
        Rls::protectTenantTable('payment_webhook_events');
        Rls::tenantForeignKey('payment_webhook_events', 'gateway_account_id', 'payment_gateway_accounts', 'SET NULL (gateway_account_id)');
        Rls::tenantForeignKey('payment_webhook_events', 'order_id', 'orders', 'SET NULL (order_id)');

        Schema::create('payment_reconciliation_issues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('order_id');
            // amount_mismatch, currency_mismatch, status_mismatch, duplicate_payment, paid_after_close
            $table->string('kind', 24);
            $table->string('expected', 200)->nullable();
            $table->string('actual', 200)->nullable();
            $table->string('gateway_ref', 120)->nullable();
            $table->timestamp('detected_at');
            $table->timestamp('resolved_at')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE payment_reconciliation_issues ADD CONSTRAINT payment_reconciliation_issues_kind_check CHECK (kind IN ('amount_mismatch', 'currency_mismatch', 'status_mismatch', 'duplicate_payment', 'paid_after_close', 'refund_mismatch'))");
        DB::statement('CREATE UNIQUE INDEX payment_reconciliation_issues_open_unique ON payment_reconciliation_issues (tenant_id, order_id, kind) WHERE resolved_at IS NULL');
        Rls::protectTenantTable('payment_reconciliation_issues');
        Rls::tenantForeignKey('payment_reconciliation_issues', 'order_id', 'orders', 'CASCADE');
        Rls::tenantForeignKey('payment_reconciliation_issues', 'resolved_by', 'memberships', 'SET NULL (resolved_by)');

        // The academy's own money: sales, gateway fees, refunds, optional
        // commission and corrections. Append-only: rows are never changed
        // or deleted; a correction is a new row.
        Schema::create('academy_ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('entry_type', 16);
            $table->uuid('order_id')->nullable();
            $table->uuid('transaction_id')->nullable();
            $table->uuid('refund_id')->nullable();
            // Positive: money in to the academy. Negative: money out.
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('provider', 16)->nullable();
            $table->string('memo', 300)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'occurred_at']);
        });
        DB::statement("ALTER TABLE academy_ledger_entries ADD CONSTRAINT academy_ledger_entries_type_check CHECK (entry_type IN ('sale', 'gateway_fee', 'refund', 'commission', 'adjustment'))");
        DB::statement("ALTER TABLE academy_ledger_entries ADD CONSTRAINT academy_ledger_entries_sign_check CHECK ((entry_type = 'sale' AND amount_minor > 0) OR (entry_type IN ('gateway_fee', 'refund', 'commission') AND amount_minor < 0) OR (entry_type = 'adjustment' AND amount_minor <> 0))");
        // One sale, fee and commission row per gateway transaction; one refund row per refund.
        DB::statement("CREATE UNIQUE INDEX academy_ledger_entries_once ON academy_ledger_entries (tenant_id, transaction_id, entry_type) WHERE transaction_id IS NOT NULL AND entry_type <> 'adjustment'");
        Rls::protectTenantTable('academy_ledger_entries');
        // Keys are RESTRICT/NO ACTION: a ledger row can never be changed by a cascade.
        Rls::tenantForeignKey('academy_ledger_entries', 'order_id', 'orders', 'RESTRICT');
        Rls::tenantForeignKey('academy_ledger_entries', 'transaction_id', 'payment_transactions', 'RESTRICT');
        Rls::tenantForeignKey('academy_ledger_entries', 'refund_id', 'refunds', 'RESTRICT');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION m3een_academy_ledger_immutable() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'academy_ledger_entries is append-only' USING ERRCODE = 'insufficient_privilege';
            END
            $$;
            CREATE TRIGGER academy_ledger_entries_no_update BEFORE UPDATE OR DELETE ON academy_ledger_entries
                FOR EACH ROW EXECUTE FUNCTION m3een_academy_ledger_immutable();
            CREATE TRIGGER academy_ledger_entries_no_truncate BEFORE TRUNCATE ON academy_ledger_entries
                FOR EACH STATEMENT EXECUTE FUNCTION m3een_academy_ledger_immutable();
            REVOKE ALL ON academy_ledger_entries FROM m3een_app;
            GRANT SELECT, INSERT ON academy_ledger_entries TO m3een_app;

            -- A gateway webhook arrives on app.m3een.io with the gateway
            -- account id in its address. This returns the academy it belongs
            -- to and nothing else; the signature is then checked with that
            -- account's secret, inside that academy's scope.
            GRANT SELECT (tenant_id, id, provider) ON payment_gateway_accounts TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_payment_account_owner(p_id uuid, p_provider text)
            RETURNS uuid
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT a.tenant_id FROM payment_gateway_accounts a
                WHERE a.id = p_id AND a.provider = p_provider
                LIMIT 1
            $$;
            ALTER FUNCTION m3een_payment_account_owner(uuid, text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_payment_account_owner(uuid, text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_payment_account_owner(uuid, text) TO m3een_app;

            -- Academies with orders still waiting for payment, failed
            -- webhook events to retry, or (p_include_paid) orders paid in the
            -- last two days: ids only, for the reconcile command.
            GRANT SELECT (tenant_id, status, created_at, paid_at) ON orders TO m3een_resolver;
            GRANT SELECT (tenant_id, status) ON payment_webhook_events TO m3een_resolver;
            -- Times come from the application (its clock and its config),
            -- so the database and the scheduler agree on what is "old".
            -- p_paid_after NULL leaves paid orders out.
            CREATE OR REPLACE FUNCTION m3een_payment_tenants_to_reconcile(p_pending_before timestamptz, p_paid_after timestamptz)
            RETURNS TABLE (tenant_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT o.tenant_id FROM orders o
                WHERE o.status = 'pending' AND o.created_at < p_pending_before
                UNION
                SELECT e.tenant_id FROM payment_webhook_events e
                WHERE e.status IN ('received', 'failed')
                UNION
                SELECT o.tenant_id FROM orders o
                WHERE p_paid_after IS NOT NULL AND o.status = 'paid' AND o.paid_at > p_paid_after
                LIMIT 5000
            $$;
            ALTER FUNCTION m3een_payment_tenants_to_reconcile(timestamptz, timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_payment_tenants_to_reconcile(timestamptz, timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_payment_tenants_to_reconcile(timestamptz, timestamptz) TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_payment_tenants_to_reconcile(timestamptz, timestamptz)');
        DB::statement('DROP FUNCTION IF EXISTS m3een_payment_account_owner(uuid, text)');
        DB::statement('ALTER TABLE enrollments DROP CONSTRAINT IF EXISTS enrollments_order_id_tenant_fk');
        DB::statement('DROP TRIGGER IF EXISTS academy_ledger_entries_no_update ON academy_ledger_entries');
        DB::statement('DROP TRIGGER IF EXISTS academy_ledger_entries_no_truncate ON academy_ledger_entries');

        foreach (['academy_ledger_entries', 'payment_reconciliation_issues', 'payment_webhook_events', 'payment_transactions', 'refunds', 'order_items', 'orders', 'payment_gateway_accounts'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP FUNCTION IF EXISTS m3een_academy_ledger_immutable()');
    }
};
