<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Tenancy\Services\TenantProvisioner;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Reference data always; two demo academies outside production.
     * Run with: php artisan db:seed --database=migrator
     */
    public function run(): void
    {
        $this->call(PermissionCatalogSeeder::class);

        if (app()->isProduction()) {
            return;
        }

        $owner = User::factory()->create(['name' => 'أحمد المعلم', 'email' => 'teacher@example.com']);
        $director = User::factory()->create(['name' => 'Sara Director', 'email' => 'director@example.com']);

        $provisioner = app(TenantProvisioner::class);
        $provisioner->provision($owner, ['name' => 'أكاديمية الأستاذ أحمد', 'slug' => 'ahmed', 'type' => 'individual']);
        $provisioner->provision($director, ['name' => 'Nile Learning Center', 'slug' => 'nile', 'type' => 'institution', 'default_locale' => 'en']);
    }
}
