<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Contribution>
 */
class ContributionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'c_'.Str::lower((string) Str::ulid()),
            'user_id' => User::factory(),
            'pool_id' => Pool::factory(),
            'amount_cents' => fake()->numberBetween(100, 10_000),
            'status' => ContributionStatus::Pending,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn () => [
            'status' => ContributionStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    public function refunded(): static
    {
        return $this->state(fn () => [
            'status' => ContributionStatus::Refunded,
            'paid_at' => now(),
            'refunded_at' => now(),
        ]);
    }
}
