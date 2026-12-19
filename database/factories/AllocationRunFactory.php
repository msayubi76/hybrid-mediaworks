<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AllocationRun;
use App\Models\Pool;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AllocationRun>
 */
class AllocationRunFactory extends Factory
{
    public function definition(): array
    {
        return [
            'pool_id' => Pool::factory(),
            'sequence' => 1,
            'supersedes_id' => null,
            'reason' => null,
            'total_cents' => 0,
            'snapshot' => ['total_cents' => 0, 'members' => []],
            'created_by_user_id' => null,
        ];
    }
}
