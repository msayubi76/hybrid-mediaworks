<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AllocationRun;
use App\Services\Pools\PoolService;
use App\Services\Allocation\AllocationRunService;
use Illuminate\Console\Command;

class AllocationHistoryCommand extends Command
{
    protected $signature = 'allocation:history {pool : Pool id}';

    protected $description = 'Show the current allocation run of a pool and its full history';

    public function handle(AllocationRunService $runs, PoolService $pools): int
    {
        $pool = $pools->find((int) $this->argument('pool'));
        if ($pool === null) {
            $this->error('Pool not found.');

            return self::FAILURE;
        }

        $this->info("Pool #{$pool->id}: {$pool->name}");

        $current = $runs->current($pool);
        if ($current === null) {
            $this->line('No runs yet.');

            return self::SUCCESS;
        }

        $this->line("Current run: #{$current->sequence} (id {$current->id}), total {$current->total_cents} cents");
        $names = array_column($current->snapshot['members'], 'name', 'id');
        $this->table(
            ['Member', 'Amount (cents)'],
            $current->lines->sortBy('member_id')->map(fn ($line) => [
                $names[$line->member_id] ?? "#{$line->member_id}",
                $line->amount_cents,
            ])->all(),
        );

        $this->line('History (newest first):');
        $this->table(
            ['Run', 'Total (cents)', 'Supersedes', 'Superseded by', 'Reason', 'Created'],
            $runs->history($pool)->map(fn (AllocationRun $run) => [
                "#{$run->sequence} (id {$run->id})",
                $run->total_cents,
                $run->supersedes_id === null ? '-' : "id {$run->supersedes_id}",
                $run->supersededBy === null ? '-' : "id {$run->supersededBy->id}",
                $run->reason ?? '-',
                $run->created_at?->toDateTimeString(),
            ])->all(),
        );

        return self::SUCCESS;
    }
}
