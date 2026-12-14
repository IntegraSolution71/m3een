<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8: analytics, marketing, SMS and WhatsApp, outgoing webhooks.
 *
 * - page_views_daily: first-party visit counts per academy page and day
 *   (no cookies, no visitor ids), for the conversion figures.
 * - coupons, coupon_redemptions: discounts on the academy's own sales.
 * - marketing_links: short tracking links (/go/{slug}) with UTM values;
 *   orders remember the link that brought the buyer.
 * - academy_settings: the academy's own Google Analytics and Meta Pixel ids.
 * - integration_accounts: two more academy-owned providers, Twilio (SMS)
 *   and WhatsApp Cloud API, plus a non-secret settings column.
 * - notification_preferences: SMS and WhatsApp opt-in, off by default.
 * - message_deliveries: one row per SMS or WhatsApp message, with the
 *   provider's delivery status.
 * - webhook_endpoints, webhook_deliveries: the academy's own signed
 *   outgoing webhooks.
 *
 * Every table holds tenant_id under forced row-level security, and every
 * reference to another academy-owned row is a composite (tenant_id, id) key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_views_daily', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // home, course or bundle; the home page uses the nil uuid.
            $table->string('subject', 8);
            $table->uuid('subject_id');
            $table->date('day');
            $table->unsignedInteger('views')->default(0);

            $table->primary(['tenant_id', 'subject', 'subject_id', 'day']);
            $table->index(['tenant_id', 'day']);
        });
        DB::statement("ALTER TABLE page_views_daily ADD CONSTRAINT page_views_daily_subject_check CHECK (subject IN ('home', 'course', 'bundle'))");
        Rls::protectTenantTable('page_views_daily');
        DB::statement('REVOKE DELETE, TRUNCATE ON page_views_daily FROM m3een_app');

        Schema::create('coupons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('description', 200)->nullable();
            $table->string('kind', 8);
            // percent: 1..100; fixed: an amount in minor units of currency.
            $table->unsignedBigInteger('value');
            $table->char('currency', 3)->nullable();
            $table->string('applies_to', 8)->default('all');
            $table->uuid('course_id')->nullable();
            $table->uuid('bundle_id')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
        });
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_code_check CHECK (code ~ '^[A-Z0-9_-]{3,32}$')");
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_kind_check CHECK ((kind = 'percent' AND value BETWEEN 1 AND 100 AND currency IS NULL) OR (kind = 'fixed' AND value > 0 AND currency ~ '^[A-Z]{3}$'))");
        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_target_check CHECK ((applies_to = 'all' AND course_id IS NULL AND bundle_id IS NULL) OR (applies_to = 'course' AND course_id IS NOT NULL AND bundle_id IS NULL) OR (applies_to = 'bundle' AND bundle_id IS NOT NULL AND course_id IS NULL))");
        DB::statement('ALTER TABLE coupons ADD CONSTRAINT coupons_dates_check CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)');
        Rls::tenantForeignKey('coupons', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('coupons', 'bundle_id', 'bundles', 'CASCADE');
        Rls::tenantForeignKey('coupons', 'created_by', 'memberships', 'SET NULL (created_by)');
        Rls::protectTenantTable('coupons');

        Schema::create('marketing_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 40);
            $table->string('name', 120);
            $table->string('target', 8)->default('home');
            $table->uuid('course_id')->nullable();
            $table->uuid('bundle_id')->nullable();
            $table->string('utm_source', 60)->nullable();
            $table->string('utm_medium', 60)->nullable();
            $table->string('utm_campaign', 60)->nullable();
            $table->unsignedBigInteger('clicks')->default(0);
            $table->boolean('is_active')->default(true);
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'slug']);
        });
        DB::statement("ALTER TABLE marketing_links ADD CONSTRAINT marketing_links_slug_check CHECK (slug ~ '^[a-z0-9][a-z0-9-]{1,39}$')");
        DB::statement("ALTER TABLE marketing_links ADD CONSTRAINT marketing_links_target_check CHECK ((target = 'home' AND course_id IS NULL AND bundle_id IS NULL) OR (target = 'course' AND course_id IS NOT NULL AND bundle_id IS NULL) OR (target = 'bundle' AND bundle_id IS NOT NULL AND course_id IS NULL))");
        Rls::tenantForeignKey('marketing_links', 'course_id', 'courses', 'CASCADE');
        Rls::tenantForeignKey('marketing_links', 'bundle_id', 'bundles', 'CASCADE');
        Rls::tenantForeignKey('marketing_links', 'created_by', 'memberships', 'SET NULL (created_by)');
        Rls::protectTenantTable('marketing_links');

        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('coupon_id')->nullable();
            $table->uuid('marketing_link_id')->nullable();
            $table->index(['tenant_id', 'coupon_id']);
            $table->index(['tenant_id', 'marketing_link_id']);
        });
        Rls::tenantForeignKey('orders', 'coupon_id', 'coupons', 'SET NULL (coupon_id)');
        Rls::tenantForeignKey('orders', 'marketing_link_id', 'marketing_links', 'SET NULL (marketing_link_id)');

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('coupon_id');
            $table->uuid('membership_id');
            // NULL when the coupon made the item free (no payment, no order).
            $table->uuid('order_id')->nullable();
            $table->unsignedBigInteger('discount_minor');
            $table->char('currency', 3);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['tenant_id', 'id']);
            // One use of a coupon per student.
            $table->unique(['tenant_id', 'coupon_id', 'membership_id']);
        });
        Rls::tenantForeignKey('coupon_redemptions', 'coupon_id', 'coupons', 'CASCADE');
        Rls::tenantForeignKey('coupon_redemptions', 'membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('coupon_redemptions', 'order_id', 'orders', 'SET NULL (order_id)');
        Rls::protectTenantTable('coupon_redemptions');
        DB::statement('REVOKE UPDATE, DELETE, TRUNCATE ON coupon_redemptions FROM m3een_app');
        DB::statement('GRANT UPDATE (order_id) ON coupon_redemptions TO m3een_app');

        DB::statement('ALTER TABLE enrollments DROP CONSTRAINT enrollments_source_check');
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_source_check CHECK (source IN ('manual', 'free', 'order', 'coupon'))");

        Schema::table('academy_settings', function (Blueprint $table) {
            $table->string('ga_measurement_id', 20)->nullable();
            $table->string('meta_pixel_id', 20)->nullable();
        });
        // Strict shapes: these values are written into a script on the site.
        DB::statement("ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_ga_check CHECK (ga_measurement_id IS NULL OR ga_measurement_id ~ '^G-[A-Z0-9]{4,16}$')");
        DB::statement("ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_pixel_check CHECK (meta_pixel_id IS NULL OR meta_pixel_id ~ '^[0-9]{6,20}$')");

        DB::statement('ALTER TABLE integration_accounts DROP CONSTRAINT integration_accounts_provider_check');
        DB::statement("ALTER TABLE integration_accounts ADD CONSTRAINT integration_accounts_provider_check CHECK (provider IN ('zoom', 'twilio', 'whatsapp'))");
        Schema::table('integration_accounts', function (Blueprint $table) {
            // Not secret: sender name, WhatsApp template names, and so on.
            $table->jsonb('settings')->default('{}');
            $table->boolean('is_enabled')->default(true);
        });

        Schema::table('notification_preferences', function (Blueprint $table) {
            $table->timestamp('sms_opted_in_at')->nullable();
            $table->timestamp('whatsapp_opted_in_at')->nullable();
        });

        Schema::table('announcements', function (Blueprint $table) {
            // Also by SMS / WhatsApp to members who opted in.
            $table->boolean('send_messages')->default(false);
        });

        Schema::create('message_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('notification_id')->nullable();
            $table->uuid('membership_id');
            $table->string('channel', 10);
            // academy: the academy's own provider account. platform: an
            // M3een-provided account sold as credits (not built yet).
            $table->string('via', 10)->default('academy');
            $table->uuid('integration_account_id')->nullable();
            // Only the last digits are kept for the delivery log.
            $table->string('to_hint', 8);
            $table->string('status', 10)->default('queued');
            $table->string('provider_message_id', 120)->nullable();
            $table->string('error', 300)->nullable();
            // Held until this time (marketing quiet hours).
            $table->timestamp('not_before')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'notification_id', 'channel']);
            $table->index(['tenant_id', 'channel', 'provider_message_id']);
            $table->index(['tenant_id', 'created_at']);
        });
        DB::statement("ALTER TABLE message_deliveries ADD CONSTRAINT message_deliveries_channel_check CHECK (channel IN ('sms', 'whatsapp'))");
        DB::statement("ALTER TABLE message_deliveries ADD CONSTRAINT message_deliveries_via_check CHECK (via IN ('academy', 'platform'))");
        DB::statement("ALTER TABLE message_deliveries ADD CONSTRAINT message_deliveries_status_check CHECK (status IN ('queued', 'sent', 'delivered', 'read', 'failed', 'skipped'))");
        Rls::tenantForeignKey('message_deliveries', 'notification_id', 'notifications', 'SET NULL (notification_id)');
        Rls::tenantForeignKey('message_deliveries', 'membership_id', 'memberships', 'CASCADE');
        Rls::tenantForeignKey('message_deliveries', 'integration_account_id', 'integration_accounts', 'SET NULL (integration_account_id)');
        Rls::protectTenantTable('message_deliveries');
        DB::statement('REVOKE DELETE, TRUNCATE ON message_deliveries FROM m3een_app');

        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('url', 500);
            $table->string('description', 200)->nullable();
            $table->jsonb('events');
            // Encrypted: the key that signs every delivery (HMAC-SHA256).
            $table->text('secret_enc');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('failures_in_row')->default(0);
            $table->timestamp('disabled_at')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE webhook_endpoints ADD CONSTRAINT webhook_endpoints_url_check CHECK (url ~ '^https://')");
        Rls::tenantForeignKey('webhook_endpoints', 'created_by', 'memberships', 'SET NULL (created_by)');
        Rls::protectTenantTable('webhook_endpoints');

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('endpoint_id');
            $table->string('event', 40);
            $table->jsonb('payload');
            $table->string('status', 10)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('last_error', 300)->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'endpoint_id', 'created_at']);
            $table->index(['status', 'next_attempt_at']);
        });
        DB::statement("ALTER TABLE webhook_deliveries ADD CONSTRAINT webhook_deliveries_status_check CHECK (status IN ('pending', 'delivered', 'failed'))");
        Rls::tenantForeignKey('webhook_deliveries', 'endpoint_id', 'webhook_endpoints', 'CASCADE');
        Rls::protectTenantTable('webhook_deliveries');

        DB::unprepared(<<<'SQL'
            -- Webhook deliveries due for another try, across academies: ids
            -- and academy ids only, for the scheduled retry command.
            GRANT SELECT (id, tenant_id, status, next_attempt_at) ON webhook_deliveries TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_due_webhook_deliveries(p_limit integer, p_now timestamptz)
            RETURNS TABLE (id uuid, tenant_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT d.id, d.tenant_id FROM webhook_deliveries d
                WHERE d.status = 'pending' AND d.next_attempt_at <= p_now
                ORDER BY d.next_attempt_at
                LIMIT p_limit
            $$;
            ALTER FUNCTION m3een_due_webhook_deliveries(integer, timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_due_webhook_deliveries(integer, timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_due_webhook_deliveries(integer, timestamptz) TO m3een_app;

            -- SMS and WhatsApp messages held for quiet hours that may now go.
            GRANT SELECT (id, tenant_id, status, not_before) ON message_deliveries TO m3een_resolver;
            CREATE OR REPLACE FUNCTION m3een_due_message_deliveries(p_limit integer, p_now timestamptz)
            RETURNS TABLE (id uuid, tenant_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = public, pg_temp
            AS $$
                SELECT m.id, m.tenant_id FROM message_deliveries m
                WHERE m.status = 'queued' AND m.not_before IS NOT NULL AND m.not_before <= p_now
                ORDER BY m.not_before
                LIMIT p_limit
            $$;
            ALTER FUNCTION m3een_due_message_deliveries(integer, timestamptz) OWNER TO m3een_resolver;
            REVOKE ALL ON FUNCTION m3een_due_message_deliveries(integer, timestamptz) FROM PUBLIC;
            GRANT EXECUTE ON FUNCTION m3een_due_message_deliveries(integer, timestamptz) TO m3een_app;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS m3een_due_message_deliveries(integer, timestamptz);
            DROP FUNCTION IF EXISTS m3een_due_webhook_deliveries(integer, timestamptz);
        SQL);

        foreach (['webhook_deliveries', 'webhook_endpoints', 'message_deliveries', 'coupon_redemptions'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('announcements', fn (Blueprint $t) => $t->dropColumn('send_messages'));
        Schema::table('notification_preferences', fn (Blueprint $t) => $t->dropColumn(['sms_opted_in_at', 'whatsapp_opted_in_at']));
        Schema::table('integration_accounts', fn (Blueprint $t) => $t->dropColumn(['settings', 'is_enabled']));
        DB::statement('ALTER TABLE integration_accounts DROP CONSTRAINT integration_accounts_provider_check');
        DB::statement("ALTER TABLE integration_accounts ADD CONSTRAINT integration_accounts_provider_check CHECK (provider IN ('zoom'))");
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT academy_settings_ga_check');
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT academy_settings_pixel_check');
        Schema::table('academy_settings', fn (Blueprint $t) => $t->dropColumn(['ga_measurement_id', 'meta_pixel_id']));
        DB::statement('ALTER TABLE enrollments DROP CONSTRAINT enrollments_source_check');
        DB::statement("ALTER TABLE enrollments ADD CONSTRAINT enrollments_source_check CHECK (source IN ('manual', 'free', 'order'))");
        Schema::table('orders', function (Blueprint $t) {
            $t->dropForeign('orders_coupon_id_tenant_fk');
            $t->dropForeign('orders_marketing_link_id_tenant_fk');
            $t->dropColumn(['coupon_id', 'marketing_link_id']);
        });

        foreach (['marketing_links', 'coupons', 'page_views_daily'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
