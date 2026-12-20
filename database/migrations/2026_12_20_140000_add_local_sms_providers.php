<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 step 10: two Egyptian SMS providers next to Twilio. An academy
 * connects its own CEQUENS or SMS Misr account; one SMS provider at a
 * time (checked in MessagingController).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE integration_accounts DROP CONSTRAINT integration_accounts_provider_check');
        DB::statement("ALTER TABLE integration_accounts ADD CONSTRAINT integration_accounts_provider_check CHECK (provider IN ('zoom', 'twilio', 'whatsapp', 'cequens', 'smsmisr'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM integration_accounts WHERE provider IN ('cequens', 'smsmisr')");
        DB::statement('ALTER TABLE integration_accounts DROP CONSTRAINT integration_accounts_provider_check');
        DB::statement("ALTER TABLE integration_accounts ADD CONSTRAINT integration_accounts_provider_check CHECK (provider IN ('zoom', 'twilio', 'whatsapp'))");
    }
};
