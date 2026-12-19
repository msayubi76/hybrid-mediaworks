<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Member;
use App\Models\Pool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pool_id' => Pool::factory(),
            'name' => fake()->name(),
            'weight' => fake()->numberBetween(1, 5),
        ];
    }
}
