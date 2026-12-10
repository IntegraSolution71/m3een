<?php

namespace Database\Factories;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Attributes only. Create academies with TenantProvisioner (or
 * Tests\Concerns\CreatesTenants), which sets the database scope that
 * row-level security requires.
 *
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'type' => Tenant::TYPE_INSTITUTION,
            'slug' => 'academy-'.Str::lower(Str::random(8)),
            'name' => fake()->company(),
            'status' => 'trial',
            'default_locale' => 'ar',
            'timezone' => 'Africa/Cairo',
        ];
    }
}
