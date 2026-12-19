<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Pools\PoolService;
use App\Services\Allocation\AllocationRunRejected;
use App\Services\Allocation\AllocationRunService;
use Illuminate\Console\Command;

/**
 * Operator command (server shell access = trusted). Runs created here have no
 * created_by user.
 */
class AllocationRunCommand extends Command
{
    protected $signature = 'allocation:run
        {pool : Pool id}
        {--reason= : Required when the pool already has a run (correction)}';

    protected $description = 'Create an allocation run for a pool (or a correction run)';

    public function handle(AllocationRunService $runs, PoolService $pools): int
    {
        $pool = $pools->find((int) $this->argument('pool'));
        if ($pool === null) {
            $this->error('Pool not found.');

            return self::FAILURE;
        }

        $reason = $this->option('reason');

        try {
            $run = $runs->create($pool, null, is_string($reason) ? $reason : null);
        } catch (AllocationRunRejected $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Created run #{$run->sequence} (id {$run->id}) for pool {$pool->name}, total {$run->total_cents} cents.");

        return self::SUCCESS;
    }
}
