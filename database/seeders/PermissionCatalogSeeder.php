<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Syncs config/m3een/permissions.php into the permissions table. Safe to
 * run on every deployment (php artisan db:seed --class=PermissionCatalogSeeder
 * --database=migrator --force).
 */
class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $rows = collect(config('m3een.permissions'))->map(fn (array $p, string $key) => [
            'key' => $key,
            'realm' => $p[0],
            'module' => $p[1],
            'description' => json_encode(['en' => $p[2], 'ar' => $p[3]], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ])->values()->all();

        DB::table('permissions')->upsert($rows, ['key'], ['realm', 'module', 'description', 'updated_at']);
    }
}
