<?php

use App\Support\Database\RowLevelSecurity as Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 3 step 3: the AI foundation.
 *
 * - ai_requests: one row per model call (feature, model, tokens, credits,
 *   outcome). Never the prompt or the answer. Append-only for the app.
 * - academy_settings.ai_enabled: AI features are off until the academy
 *   turns them on; ai_student_daily_cap: questions a student may ask the
 *   study assistant per day (default 30).
 * - plan entitlements ai_features and ai_credits_per_month with the draft
 *   allowances (trial 50, basic 200, professional 1,000, business 3,000,
 *   enterprise 10,000), and a draft monthly add-on of 1,000 credits.
 *   1 credit = US$0.01 of model cost. All editable in the admin console.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            // Who asked, when a person did (null for scheduled jobs).
            $table->uuid('membership_id')->nullable();
            $table->string('feature', 32);
            $table->string('model', 64);
            $table->string('status', 12);
            $table->string('error', 64)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->decimal('credits', 12, 4)->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at');

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'membership_id', 'feature', 'created_at']);
        });
        DB::statement("ALTER TABLE ai_requests ADD CONSTRAINT ai_requests_status_check CHECK (status IN ('ok', 'refused', 'error'))");
        DB::statement('ALTER TABLE ai_requests ADD CONSTRAINT ai_requests_credits_check CHECK (credits >= 0)');
        Rls::protectTenantTable('ai_requests');
        Rls::tenantForeignKey('ai_requests', 'membership_id', 'memberships', 'SET NULL (membership_id)');
        DB::statement('REVOKE UPDATE, DELETE, TRUNCATE ON ai_requests FROM m3een_app');

        Schema::table('academy_settings', function (Blueprint $table) {
            $table->boolean('ai_enabled')->default(false);
            $table->unsignedSmallInteger('ai_student_daily_cap')->default(30);
        });
        DB::statement('ALTER TABLE academy_settings ADD CONSTRAINT academy_settings_ai_cap_check CHECK (ai_student_daily_cap BETWEEN 0 AND 200)');

        $now = now();
        $credits = ['trial' => 50, 'basic' => 200, 'professional' => 1000, 'business' => 3000, 'enterprise' => 10000];
        foreach (DB::table('plans')->get(['id', 'code']) as $plan) {
            foreach (['ai_features' => 1, 'ai_credits_per_month' => $credits[$plan->code] ?? 0] as $key => $value) {
                DB::table('plan_entitlements')->insertOrIgnore([
                    'id' => (string) Str::uuid(), 'plan_id' => $plan->id, 'key' => $key, 'value' => $value,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if (! DB::table('addons')->where('code', 'ai_credits_1000')->exists()) {
            $id = (string) Str::uuid();
            DB::table('addons')->insert([
                'id' => $id, 'code' => 'ai_credits_1000',
                'name' => json_encode(['ar' => '1000 رصيد ذكاء اصطناعي شهريًا', 'en' => 'AI pack +1,000 credits a month'], JSON_UNESCAPED_UNICODE),
                'entitlement_key' => 'ai_credits_per_month', 'increment' => 1000,
                'plan_codes' => json_encode(['basic', 'professional', 'business']),
                'max_quantity' => 20, 'sort_order' => 10, 'created_at' => $now, 'updated_at' => $now,
            ]);
            // Draft price: EGP 750 a month for US$10 of model cost.
            foreach (['month' => 75000, 'year' => 750000] as $interval => $amount) {
                DB::table('addon_prices')->insert([
                    'id' => (string) Str::uuid(), 'addon_id' => $id, 'currency' => 'EGP', 'interval' => $interval,
                    'amount_minor' => $amount, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('plan_entitlements')->whereIn('key', ['ai_features', 'ai_credits_per_month'])->delete();
        DB::statement('ALTER TABLE academy_settings DROP CONSTRAINT IF EXISTS academy_settings_ai_cap_check');
        Schema::table('academy_settings', function (Blueprint $table) {
            $table->dropColumn(['ai_enabled', 'ai_student_daily_cap']);
        });
        Schema::dropIfExists('ai_requests');
    }
};
