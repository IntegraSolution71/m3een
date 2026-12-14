<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 9 (SEC-06): a file key may not climb out of its academy's folder.
 *
 * The existing check makes every key start with tenants/<tenant_id>/, but
 * "tenants/<a>/../<b>/x" also starts that way and storage drivers resolve
 * it into academy b's folder. Keys are built by the app from fixed parts,
 * so no row has one; this makes the database refuse it anyway.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE files ADD CONSTRAINT files_storage_key_no_traversal
            CHECK (storage_key NOT LIKE '%..%' AND storage_key NOT LIKE '%\\%' AND storage_key NOT LIKE '%//%')
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE files DROP CONSTRAINT IF EXISTS files_storage_key_no_traversal');
    }
};
