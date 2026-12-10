<?php

namespace Database\Factories;

use App\Modules\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        return [
            'name' => ['ar' => 'فرع '.fake()->city(), 'en' => fake()->city().' branch'],
            'address' => fake()->address(),
            'phone' => fake()->numerify('+2010########'),
        ];
    }
}
