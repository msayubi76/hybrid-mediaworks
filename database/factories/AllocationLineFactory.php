<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AllocationLine;
use App\Models\AllocationRun;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AllocationLine>
 */
class AllocationLineFactory extends Factory
{
    public function definition(): array
    {
        return [
            'allocation_run_id' => AllocationRun::factory(),
            'member_id' => Member::factory(),
            'amount_cents' => 0,
        ];
    }
}
