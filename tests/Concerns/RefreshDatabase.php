<?php

namespace Tests\Concerns;

use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase as BaseRefreshDatabase;

/**
 * Like Laravel's RefreshDatabase, but migrations run as m3een_migrator
 * (the schema owner) while the tests themselves run as m3een_app, the
 * role the real application uses, which cannot bypass row-level security.
 */
trait RefreshDatabase
{
    use BaseRefreshDatabase {
        migrateFreshUsing as baseMigrateFreshUsing;
    }

    /** @return array<string, mixed> */
    protected function migrateFreshUsing(): array
    {
        return [
            ...$this->baseMigrateFreshUsing(),
            '--database' => 'migrator',
            '--seed' => true,
            '--seeder' => PermissionCatalogSeeder::class,
        ];
    }
}
