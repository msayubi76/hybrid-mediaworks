<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Pool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pool>
 */
class PoolFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->city().' Pool',
        ];
    }
}
