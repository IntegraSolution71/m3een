<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| Phase 6: M3een subscriptions and Bedaya's own billing.
|
| Two kinds of table:
|
| - The catalogue (plans, plan_prices, plan_entitlements, addons,
|   addon_prices, billing_settings) belongs to the platform, has no
|   tenant_id, and is edited by Bedaya staff in the admin console. Every
|   price, limit and rule is a row, not a constant in the code.
|
| - Each academy's subscription, add-ons, overrides, usage, invoices,
|   payments and Bedaya's revenue ledger have a tenant_id, forced
|   row-level security and composite (tenant_id, id) keys, like every
|   other academy table.
|
| This is Bedaya's money only. Academy revenue (phase 5: orders,
| payment_transactions, academy_ledger_entries) never shares a table, a
| row or a report with these.
*/
return new class extends Migration
{
    public function up(): void
    {
        $this->catalogue();
        $this->subscriptions();
        $this->invoices();
        $this->ledger();
        $this->functions();
        $this->seed();
    }

    private function catalogue(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            // {"ar": "...", "en": "..."}
            $table->jsonb('name');
            $table->jsonb('description')->nullable();
            // null: for both kinds of academy.
            $table->string('tenant_type', 16)->nullable();
            // Shown on the academy's plan page and pricing page.
            $table->boolean('is_public')->default(true);
            // The plan every new academy starts on; exactly one.
            $table->boolean('is_trial')->default(false);
            // Priced by contract only (no self-serve price).
            $table->boolean('is_custom')->default(false);
            $table->string('status', 12)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE plans ADD CONSTRAINT plans_status_check CHECK (status IN ('active', 'archived'))");
        DB::statement("ALTER TABLE plans ADD CONSTRAINT plans_tenant_type_check CHECK (tenant_type IS NULL OR tenant_type IN ('individual', 'institution'))");
        DB::statement("ALTER TABLE plans ADD CONSTRAINT plans_code_check CHECK (code ~ '^[a-z0-9_]{2,32}$')");
        DB::statement('CREATE UNIQUE INDEX plans_one_trial ON plans (is_trial) WHERE is_trial');

        Schema::create('plan_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->string('interval', 8);
            $table->unsignedBigInteger('amount_minor');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['plan_id', 'currency', 'interval']);
        });
        DB::statement("ALTER TABLE plan_prices ADD CONSTRAINT plan_prices_interval_check CHECK (interval IN ('month', 'year'))");
        DB::statement("ALTER TABLE plan_prices ADD CONSTRAINT plan_prices_currency_check CHECK (currency ~ '^[A-Z]{3}$')");

        // One row per plan and key from config/m3een/entitlements.php.
        // Limits: value is the number, NULL means unlimited. Features: 1 or 0.
        Schema::create('plan_entitlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('key', 48);
            $table->bigInteger('value')->nullable();
            $table->timestamps();

            $table->unique(['plan_id', 'key']);
        });
        DB::statement('ALTER TABLE plan_entitlements ADD CONSTRAINT plan_entitlements_value_check CHECK (value IS NULL OR value >= 0)');

        Schema::create('addons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code', 32)->unique();
            $table->jsonb('name');
            // The entitlement each unit raises, and by how much.
            $table->string('entitlement_key', 48);
            $table->unsignedBigInteger('increment');
            // Plan codes it can be bought on.
            $table->jsonb('plan_codes');
            $table->unsignedSmallInteger('max_quantity')->default(20);
            $table->string('status', 12)->default('active');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
        DB::statement("ALTER TABLE addons ADD CONSTRAINT addons_status_check CHECK (status IN ('active', 'archived'))");
        DB::statement("ALTER TABLE addons ADD CONSTRAINT addons_code_check CHECK (code ~ '^[a-z0-9_]{2,32}$')");
        DB::statement('ALTER TABLE addons ADD CONSTRAINT addons_increment_check CHECK (increment > 0)');

        Schema::create('addon_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('addon_id')->constrained('addons')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->string('interval', 8);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['addon_id', 'currency', 'interval']);
        });
        DB::statement("ALTER TABLE addon_prices ADD CONSTRAINT addon_prices_interval_check CHECK (interval IN ('month', 'year'))");

        // Rules that are settings, not constants: trial length, grace
        // period, how long an academy stays read-only before suspension...
        Schema::create('billing_settings', function (Blueprint $table) {
            $table->string('key', 48)->primary();
            $table->jsonb('value');
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
    }

    private function subscriptions(): void
    {
        // One current subscription per academy. Its history is in
        // subscription_events and the audit log.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('plan_id');
            // trialing, active, past_due, read_only, suspended, cancelled
            $table->string('status', 12);
            // self_serve: chosen and paid by the academy; manual: set by
            // Bedaya staff (bank transfer, special case); enterprise: contract.
            $table->string('kind', 12)->default('self_serve');
            // null while on trial.
            $table->string('interval', 8)->nullable();
            $table->char('currency', 3)->default('EGP');
            // A negotiated price per interval (enterprise, special terms).
            $table->unsignedBigInteger('price_override_minor')->nullable();
            // What was paid for the current period (for upgrade credit).
            $table->unsignedBigInteger('period_amount_minor')->default(0);
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('read_only_ends_at')->nullable();
            // Renewal invoices are issued only when this is on.
            $table->boolean('auto_renew')->default(true);
            $table->boolean('cancel_at_period_end')->default(false);
            $table->string('cancel_reason', 500)->nullable();
            // A cheaper plan or interval chosen for the next period.
            $table->uuid('scheduled_plan_id')->nullable();
            $table->string('scheduled_interval', 8)->nullable();
            $table->string('contract_reference', 120)->nullable();
            $table->text('contract_notes')->nullable();
            // Locked by Bedaya staff (abuse, dispute): paying does not reopen it.
            $table->timestamp('locked_at')->nullable();
            $table->string('lock_reason', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->unique('tenant_id');
            $table->unique(['tenant_id', 'id']);
            $table->index(['status', 'current_period_end']);
        });
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status_check CHECK (status IN ('trialing', 'active', 'past_due', 'read_only', 'suspended', 'cancelled'))");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_kind_check CHECK (kind IN ('self_serve', 'manual', 'enterprise'))");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_interval_check CHECK (interval IS NULL OR interval IN ('month', 'year'))");
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_scheduled_interval_check CHECK (scheduled_interval IS NULL OR scheduled_interval IN ('month', 'year'))");
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_period_check CHECK (current_period_end IS NULL OR current_period_start IS NULL OR current_period_end > current_period_start)');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_plan_fk FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_scheduled_plan_fk FOREIGN KEY (scheduled_plan_id) REFERENCES plans (id) ON DELETE SET NULL');
        Rls::protectTenantTable('subscriptions');

        Schema::create('subscription_addons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('subscription_id');
            $table->uuid('addon_id');
            $table->unsignedSmallInteger('quantity');
            // A lower quantity that starts with the next period.
            $table->unsignedSmallInteger('scheduled_quantity')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'subscription_id', 'addon_id']);
        });
        DB::statement('ALTER TABLE subscription_addons ADD CONSTRAINT subscription_addons_quantity_check CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE subscription_addons ADD CONSTRAINT subscription_addons_addon_fk FOREIGN KEY (addon_id) REFERENCES addons (id) ON DELETE RESTRICT');
        Rls::protectTenantTable('subscription_addons');
        Rls::tenantForeignKey('subscription_addons', 'subscription_id', 'subscriptions', 'CASCADE');

        // Enterprise and negotiated terms: a value that replaces the plan's
        // (plus add-ons) for one key. Every change is in the audit log.
        Schema::create('tenant_entitlement_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('key', 48);
            $table->bigInteger('value')->nullable();
            $table->string('reason', 500);
            // A Bedaya staff member (platform user, not an academy member).
            $table->uuid('approved_by')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'key']);
        });
        DB::statement('ALTER TABLE tenant_entitlement_overrides ADD CONSTRAINT tenant_entitlement_overrides_value_check CHECK (value IS NULL OR value >= 0)');
        Rls::protectTenantTable('tenant_entitlement_overrides');

        // Metered usage that the database cannot count itself (streaming
        // bandwidth reported by the video provider). period: first day of
        // the month.
        Schema::create('usage_counters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('metric', 32);
            $table->date('period');
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'metric', 'period']);
        });
        DB::statement("ALTER TABLE usage_counters ADD CONSTRAINT usage_counters_metric_check CHECK (metric IN ('bandwidth_bytes', 'video_storage_bytes'))");
        Rls::protectTenantTable('usage_counters');

        // What happened to the subscription, in order: trial started, plan
        // chosen, renewed, past due, read-only, suspended, reactivated...
        Schema::create('subscription_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('subscription_id');
            $table->string('type', 32);
            $table->string('from_status', 12)->nullable();
            $table->string('to_status', 12)->nullable();
            $table->jsonb('data')->nullable();
            $table->uuid('actor_user_id')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'occurred_at']);
        });
        Rls::protectTenantTable('subscription_events');
        Rls::tenantForeignKey('subscription_events', 'subscription_id', 'subscriptions', 'CASCADE');
    }

    private function invoices(): void
    {

        Schema::create('saas_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('subscription_id');
            // M3-2026-001001; unique across the platform.
            $table->string('number', 24)->unique();
            // new_period: a plan from the day it is paid (first purchase,
            //   upgrade, reactivation); renewal: the next period;
            //   addon: more add-on units for the rest of the period;
            //   service: anything else Bedaya bills (setup, design work).
            $table->string('purpose', 12);
            // open, paid, void
            $table->string('status', 8)->default('open');
            $table->char('currency', 3);
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->uuid('plan_id')->nullable();
            $table->string('interval', 8)->nullable();
            // The period it pays for; for new_period the real start is the
            // payment date.
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('due_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            // How it was paid: gateway, bank_transfer, cash, credit (nothing to pay).
            $table->string('paid_via', 16)->nullable();
            // Gateway checkout state (Bedaya's own merchant account).
            $table->string('provider', 16)->nullable();
            $table->string('gateway_ref', 120)->nullable();
            $table->string('gateway_order_ref', 120)->nullable();
            $table->text('checkout_url')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            // Set when a person must look at it: amount_mismatch,
            // currency_mismatch, paid_twice, paid_after_void.
            $table->string('review_reason', 24)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->uuid('issued_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status', 'due_at']);
        });
        // Invoice numbers come from one platform-wide sequence, dropped with the table.
        DB::statement('CREATE SEQUENCE saas_invoice_number_seq START 1001 OWNED BY saas_invoices.number');
        DB::statement('GRANT USAGE ON SEQUENCE saas_invoice_number_seq TO m3een_app');
        DB::statement("ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_purpose_check CHECK (purpose IN ('new_period', 'renewal', 'addon', 'service'))");
        DB::statement("ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_status_check CHECK (status IN ('open', 'paid', 'void'))");
        DB::statement("ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_paid_via_check CHECK (paid_via IS NULL OR paid_via IN ('gateway', 'bank_transfer', 'cash', 'credit'))");
        DB::statement('ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_total_check CHECK (total_minor = subtotal_minor - credit_minor)');
        DB::statement("ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_review_check CHECK (review_reason IS NULL OR review_reason IN ('amount_mismatch', 'currency_mismatch', 'paid_twice', 'paid_after_void'))");
        DB::statement("ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_period_check CHECK (purpose NOT IN ('new_period', 'renewal') OR (plan_id IS NOT NULL AND interval IS NOT NULL AND period_start IS NOT NULL AND period_end > period_start))");
        DB::statement('CREATE UNIQUE INDEX saas_invoices_gateway_ref_unique ON saas_invoices (provider, gateway_ref) WHERE gateway_ref IS NOT NULL');
        // At most one open renewal invoice for the same period.
        DB::statement("CREATE UNIQUE INDEX saas_invoices_one_open_renewal ON saas_invoices (tenant_id, subscription_id, period_start) WHERE purpose = 'renewal' AND status = 'open'");
        DB::statement('ALTER TABLE saas_invoices ADD CONSTRAINT saas_invoices_plan_fk FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE RESTRICT');
        Rls::protectTenantTable('saas_invoices');
        Rls::tenantForeignKey('saas_invoices', 'subscription_id', 'subscriptions', 'RESTRICT');

        Schema::create('saas_invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('invoice_id');
            // plan, addon, service
            $table->string('kind', 8);
            $table->uuid('plan_id')->nullable();
            $table->uuid('addon_id')->nullable();
            // {"ar": "...", "en": "..."} or a plain description.
            $table->jsonb('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE saas_invoice_lines ADD CONSTRAINT saas_invoice_lines_kind_check CHECK (kind IN ('plan', 'addon', 'service'))");
        DB::statement('ALTER TABLE saas_invoice_lines ADD CONSTRAINT saas_invoice_lines_plan_fk FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE saas_invoice_lines ADD CONSTRAINT saas_invoice_lines_addon_fk FOREIGN KEY (addon_id) REFERENCES addons (id) ON DELETE RESTRICT');
        Rls::protectTenantTable('saas_invoice_lines');
        Rls::tenantForeignKey('saas_invoice_lines', 'invoice_id', 'saas_invoices', 'CASCADE');

        Schema::create('saas_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('invoice_id');
            // gateway, bank_transfer, cash
            $table->string('method', 16);
            $table->string('provider', 16)->nullable();
            // The gateway's transaction id or the bank reference.
            $table->string('reference', 120);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            // webhook, query (server-side status call), manual (staff)
            $table->string('confirmed_by', 8);
            $table->uuid('recorded_by')->nullable();
            $table->jsonb('raw')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE saas_payments ADD CONSTRAINT saas_payments_method_check CHECK (method IN ('gateway', 'bank_transfer', 'cash'))");
        DB::statement("ALTER TABLE saas_payments ADD CONSTRAINT saas_payments_confirmed_check CHECK (confirmed_by IN ('webhook', 'query', 'manual'))");
        DB::statement('ALTER TABLE saas_payments ADD CONSTRAINT saas_payments_amount_check CHECK (amount_minor > 0)');
        // A gateway transaction or bank reference is recorded once.
        // A bank or cash reference is unique within one academy (two
        // academies may both have a receipt "R-1"); a gateway transaction
        // is unique across the platform, since it is Bedaya's own account.
        DB::statement('CREATE UNIQUE INDEX saas_payments_reference_unique ON saas_payments (tenant_id, method, coalesce(provider, \'\'), reference)');
        DB::statement('CREATE UNIQUE INDEX saas_payments_gateway_ref_unique ON saas_payments (provider, reference) WHERE method = \'gateway\'');
        Rls::protectTenantTable('saas_payments');
        Rls::tenantForeignKey('saas_payments', 'invoice_id', 'saas_invoices', 'RESTRICT');

        Schema::create('saas_webhook_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('provider', 16);
            $table->string('event_id', 160);
            $table->string('event_type', 80)->nullable();
            $table->uuid('invoice_id')->nullable();
            $table->jsonb('payload');
            $table->string('status', 12)->default('received');
            $table->string('last_error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['provider', 'event_id']);
        });
        DB::statement("ALTER TABLE saas_webhook_events ADD CONSTRAINT saas_webhook_events_status_check CHECK (status IN ('received', 'processed', 'ignored', 'failed'))");
        Rls::protectTenantTable('saas_webhook_events');
        Rls::tenantForeignKey('saas_webhook_events', 'invoice_id', 'saas_invoices', 'SET NULL (invoice_id)');
    }

    private function ledger(): void
    {
        // Bedaya's revenue from each academy. Append-only, like the
        // academy ledger, and never mixed with it.
        Schema::create('platform_ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            // charge (money in), refund (money back), adjustment
            $table->string('entry_type', 12);
            // subscription, addon, service
            $table->string('revenue_type', 12);
            $table->uuid('invoice_id')->nullable();
            $table->uuid('payment_id')->nullable();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('memo', 300)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'occurred_at']);
        });
        DB::statement("ALTER TABLE platform_ledger_entries ADD CONSTRAINT platform_ledger_entries_type_check CHECK (entry_type IN ('charge', 'refund', 'adjustment'))");
        DB::statement("ALTER TABLE platform_ledger_entries ADD CONSTRAINT platform_ledger_entries_revenue_check CHECK (revenue_type IN ('subscription', 'addon', 'service'))");
        DB::statement("ALTER TABLE platform_ledger_entries ADD CONSTRAINT platform_ledger_entries_sign_check CHECK ((entry_type = 'charge' AND amount_minor > 0) OR (entry_type = 'refund' AND amount_minor < 0) OR (entry_type = 'adjustment' AND amount_minor <> 0))");
        DB::statement("CREATE UNIQUE INDEX platform_ledger_entries_once ON platform_ledger_entries (tenant_id, payment_id, revenue_type) WHERE payment_id IS NOT NULL AND entry_type = 'charge'");
        Rls::protectTenantTable('platform_ledger_entries');
        Rls::tenantForeignKey('platform_ledger_entries', 'invoice_id', 'saas_invoices', 'RESTRICT');
        Rls::tenantForeignKey('platform_ledger_entries', 'payment_id', 'saas_payments', 'RESTRICT');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION m3een_platform_ledger_immutable() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'platform_ledger_entries is append-only' USING ERRCODE = 'insufficient_privilege';
            END
            $$;
            CREATE TRIGGER platform_ledger_entries_no_update BEFORE UPDATE OR DELETE ON platform_ledger_entries
                FOR EACH ROW EXECUTE FUNCTION m3een_platform_ledger_immutable();
            CREATE TRIGGER platform_ledger_entries_no_truncate BEFORE TRUNCATE ON platform_ledger_entries
                FOR EACH STATEMENT EXECUTE FUNCTION m3een_platform_ledger_immutable();
            REVOKE ALL ON platform_ledger_entries FROM m3een_app;
            GRANT SELECT, INSERT ON platform_ledger_entries TO m3een_app;
            -- Payments are facts: never edited or removed by the application.
            REVOKE UPDATE, DELETE ON saas_payments FROM m3een_app;
            REVOKE DELETE ON saas_invoices, saas_invoice_lines, subscriptions, subscription_events FROM m3een_app;
            -- The catalogue is archived, never deleted (invoices point at it).
            REVOKE DELETE ON plans, plan_prices, plan_entitlements, addons, addon_prices FROM m3een_app;
        SQL);
    }

    /**
     * SECURITY DEFINER functions owned by m3een_resolver. Each answers one
     * question for code that runs before (or across) academy scopes, and
     * returns ids or commercial totals only, never academy content.
     */
    private function functions(): void
    {
        DB::unprepared(<<<'SQL'
            -- A billing webhook names an invoice (our number or the gateway's
            -- checkout id). This returns its academy and nothing else.
            GRANT SELECT (tenant_id, id, number, provider, gateway_ref) ON saas_invoices TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_saas_invoice_owner(p_number text, p_provider text, p_gateway_ref text)
            RETURNS TABLE (tenant_id uuid, invoice_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT i.tenant_id, i.id FROM saas_invoices i
                WHERE (p_number IS NOT NULL AND i.number = p_number)
                   OR (p_gateway_ref IS NOT NULL AND i.provider = p_provider AND i.gateway_ref = p_gateway_ref)
                LIMIT 1
            $$;
            ALTER FUNCTION m3een_saas_invoice_owner(text, text, text) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_saas_invoice_owner(text, text, text) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_saas_invoice_owner(text, text, text) TO m3een_app;

            -- Academies whose subscription has something due by p_until
            -- (trial end, renewal notice, period end, grace end, read-only
            -- end) or an invoice waiting on the gateway: ids only, for the
            -- billing command. Times come from the application.
            GRANT SELECT (tenant_id, status, trial_ends_at, current_period_end, grace_ends_at, read_only_ends_at, auto_renew, cancel_at_period_end) ON subscriptions TO m3een_resolver;
            GRANT SELECT (tenant_id, status, gateway_ref) ON saas_invoices TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_billing_tenants_due(p_now timestamptz, p_until timestamptz)
            RETURNS TABLE (tenant_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT s.tenant_id FROM subscriptions s
                WHERE (s.status = 'trialing' AND s.trial_ends_at <= p_now)
                   OR (s.status IN ('active', 'past_due') AND s.current_period_end <= p_until)
                   OR (s.status = 'past_due' AND s.grace_ends_at <= p_now)
                   OR (s.status = 'read_only' AND s.read_only_ends_at <= p_now)
                UNION
                SELECT i.tenant_id FROM saas_invoices i
                WHERE i.status = 'open' AND i.gateway_ref IS NOT NULL
            $$;
            ALTER FUNCTION m3een_billing_tenants_due(timestamptz, timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_billing_tenants_due(timestamptz, timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_billing_tenants_due(timestamptz, timestamptz) TO m3een_app;

            -- The Super Admin's list of academies with their commercial
            -- state. No academy content (courses, students, orders) is read.
            GRANT SELECT (id, slug, name, type, status, created_at) ON tenants TO m3een_resolver;
            GRANT SELECT (tenant_id, plan_id, status, kind, interval, current_period_end, trial_ends_at, locked_at) ON subscriptions TO m3een_resolver;
            GRANT SELECT (id, code) ON plans TO m3een_resolver;
            GRANT SELECT (tenant_id, status, total_minor, currency) ON saas_invoices TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_platform_billing_directory()
            RETURNS TABLE (
                tenant_id uuid, slug text, name text, type text, tenant_status text, created_at timestamptz,
                plan_code text, status text, kind text, "interval" text,
                current_period_end timestamptz, trial_ends_at timestamptz, locked boolean,
                open_invoices bigint, open_minor bigint
            )
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT t.id, t.slug::text, t.name::text, t.type::text, t.status::text, t.created_at,
                       p.code::text, s.status::text, s.kind::text, s.interval::text,
                       s.current_period_end, s.trial_ends_at, s.locked_at IS NOT NULL,
                       (SELECT count(*) FROM saas_invoices i WHERE i.tenant_id = t.id AND i.status = 'open'),
                       (SELECT coalesce(sum(i.total_minor), 0)::bigint FROM saas_invoices i WHERE i.tenant_id = t.id AND i.status = 'open')
                FROM tenants t
                LEFT JOIN subscriptions s ON s.tenant_id = t.id
                LEFT JOIN plans p ON p.id = s.plan_id
                ORDER BY t.created_at DESC
            $$;
            ALTER FUNCTION m3een_platform_billing_directory() OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_billing_directory() FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_billing_directory() TO m3een_app;

            -- Bedaya's revenue, from its own ledger only, per month, currency
            -- and revenue type.
            GRANT SELECT (tenant_id, entry_type, revenue_type, amount_minor, currency, occurred_at) ON platform_ledger_entries TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_platform_revenue(p_from timestamptz, p_to timestamptz)
            RETURNS TABLE (month date, currency text, revenue_type text, entry_type text, amount_minor bigint, academies bigint)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT date_trunc('month', l.occurred_at)::date, l.currency::text, l.revenue_type::text, l.entry_type::text,
                       sum(l.amount_minor)::bigint, count(DISTINCT l.tenant_id)
                FROM platform_ledger_entries l
                WHERE l.occurred_at >= p_from AND l.occurred_at < p_to
                GROUP BY 1, 2, 3, 4
                ORDER BY 1, 2, 3, 4
            $$;
            ALTER FUNCTION m3een_platform_revenue(timestamptz, timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_platform_revenue(timestamptz, timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_platform_revenue(timestamptz, timestamptz) TO m3een_app;
        SQL);
    }

    /**
     * The draft catalogue from the pricing document (v2, 2026-12-09). Every
     * number is a guess to be confirmed, and every one is editable in the
     * admin console; nothing reads these values from the code.
     */
    private function seed(): void
    {
        $now = now();
        $plans = [
            // code, ar, en, type, public, trial, custom, sort, month, year
            ['trial', 'تجربة مجانية', 'Free trial', true, true, false, 0, null, null],
            ['basic', 'الأساسية', 'Basic', true, false, false, 10, 69900, 699000],
            ['professional', 'الاحترافية', 'Professional', true, false, false, 20, 179900, 1799000],
            ['business', 'الأعمال', 'Business', true, false, false, 30, 499900, 4999000],
            ['enterprise', 'المؤسسات', 'Enterprise', true, false, true, 40, null, null],
        ];
        // students, courses, teachers, staff, storage GB, bandwidth GB, live, domains, reports, marketing, api, hide footer
        $limits = [
            'trial' => [50, 3, 1, 0, 5, 50, 2, 0, 0, 0, 0, 0],
            'basic' => [300, 15, 1, 1, 50, 500, 8, 0, 0, 1, 0, 0],
            'professional' => [1500, null, 3, 3, 200, 1536, 40, 1, 1, 1, 0, 1],
            'business' => [7500, null, 15, 15, 1024, 5120, null, 3, 1, 1, 1, 1],
            'enterprise' => [null, null, null, null, null, null, null, 10, 1, 1, 1, 1],
        ];
        $keys = [
            'max_active_students', 'max_published_courses', 'max_teachers', 'max_staff', 'storage_gb',
            'bandwidth_gb', 'live_sessions_per_month', 'custom_domains', 'advanced_reports',
            'marketing_tools', 'api_access', 'hide_powered_by',
        ];
        $planIds = [];

        foreach ($plans as [$code, $ar, $en, $public, $trial, $custom, $sort, $month, $year]) {
            $id = (string) Str::uuid();
            $planIds[$code] = $id;
            DB::table('plans')->insert([
                'id' => $id, 'code' => $code, 'name' => json_encode(['ar' => $ar, 'en' => $en], JSON_UNESCAPED_UNICODE),
                'is_public' => $public, 'is_trial' => $trial, 'is_custom' => $custom, 'sort_order' => $sort,
                'created_at' => $now, 'updated_at' => $now,
            ]);

            foreach (['month' => $month, 'year' => $year] as $interval => $amount) {
                if ($amount !== null) {
                    DB::table('plan_prices')->insert([
                        'id' => (string) Str::uuid(), 'plan_id' => $id, 'currency' => 'EGP', 'interval' => $interval,
                        'amount_minor' => $amount, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }

            foreach ($keys as $i => $key) {
                DB::table('plan_entitlements')->insert([
                    'id' => (string) Str::uuid(), 'plan_id' => $id, 'key' => $key, 'value' => $limits[$code][$i],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        $addons = [
            // code, ar, en, key, increment, plans, monthly price
            ['storage_100gb', 'مساحة تخزين إضافية 100 جيجابايت', 'Storage pack +100 GB', 'storage_gb', 100, ['basic', 'professional', 'business'], 15000],
            ['bandwidth_1tb', 'باقة بث إضافية 1 تيرابايت', 'Bandwidth pack +1 TB', 'bandwidth_gb', 1024, ['basic', 'professional', 'business'], 50000],
            ['students_500', '500 طالب نشط إضافي', 'Student pack +500 active students', 'max_active_students', 500, ['basic', 'professional', 'business'], 30000],
            ['teacher_seat', 'مقعد معلم إضافي', 'Extra teacher seat', 'max_teachers', 1, ['professional', 'business'], 50000],
            ['custom_domain', 'نطاق خاص', 'Custom domain', 'custom_domains', 1, ['basic'], 15000],
        ];

        foreach ($addons as $sort => [$code, $ar, $en, $key, $increment, $planCodes, $monthly]) {
            $id = (string) Str::uuid();
            DB::table('addons')->insert([
                'id' => $id, 'code' => $code, 'name' => json_encode(['ar' => $ar, 'en' => $en], JSON_UNESCAPED_UNICODE),
                'entitlement_key' => $key, 'increment' => $increment, 'plan_codes' => json_encode($planCodes),
                'max_quantity' => $code === 'custom_domain' ? 1 : 20, 'sort_order' => $sort,
                'created_at' => $now, 'updated_at' => $now,
            ]);

            foreach (['month' => $monthly, 'year' => $monthly * 10] as $interval => $amount) {
                DB::table('addon_prices')->insert([
                    'id' => (string) Str::uuid(), 'addon_id' => $id, 'currency' => 'EGP', 'interval' => $interval,
                    'amount_minor' => $amount, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach ([
            'trial_days' => 14,
            'grace_days' => 7,
            'read_only_days' => 30,
            'renewal_notice_days' => 7,
            'invoice_due_days' => 7,
            'limit_warning_percent' => 80,
            'currency' => 'EGP',
        ] as $key => $value) {
            DB::table('billing_settings')->insert(['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS m3een_platform_revenue(timestamptz, timestamptz)');
        DB::statement('DROP FUNCTION IF EXISTS m3een_platform_billing_directory()');
        DB::statement('DROP FUNCTION IF EXISTS m3een_billing_tenants_due(timestamptz, timestamptz)');
        DB::statement('DROP FUNCTION IF EXISTS m3een_saas_invoice_owner(text, text, text)');
        DB::statement('DROP TRIGGER IF EXISTS platform_ledger_entries_no_update ON platform_ledger_entries');
        DB::statement('DROP TRIGGER IF EXISTS platform_ledger_entries_no_truncate ON platform_ledger_entries');

        foreach ([
            'platform_ledger_entries', 'saas_webhook_events', 'saas_payments', 'saas_invoice_lines', 'saas_invoices',
            'subscription_events', 'usage_counters', 'tenant_entitlement_overrides', 'subscription_addons',
            'subscriptions', 'billing_settings', 'addon_prices', 'addons', 'plan_entitlements', 'plan_prices', 'plans',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        DB::statement('DROP SEQUENCE IF EXISTS saas_invoice_number_seq');
        DB::statement('DROP FUNCTION IF EXISTS m3een_platform_ledger_immutable()');
    }
};
