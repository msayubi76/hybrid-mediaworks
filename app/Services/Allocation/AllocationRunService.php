<?php

declare(strict_types=1);

namespace App\Services\Allocation;

use App\Models\AllocationRun;
use App\Models\Pool;
use App\Models\User;
use App\Services\Payments\PaymentService;
use App\Services\Pools\PoolService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Creates and reads allocation runs. Owns allocation_runs and allocation_lines.
 * Gets money from PaymentService and members from PoolService, never from their tables.
 */
final class AllocationRunService
{
    public function __construct(
        private readonly AllocationCalculator $calculator,
        private readonly PaymentService $payments,
        private readonly PoolService $pools,
    ) {}

    /**
     * Create a run for the pool. If the pool already has a run, the new run
     * supersedes the current one and a reason is required.
     *
     * @throws AllocationRunRejected
     */
    public function create(Pool $pool, ?User $createdBy, ?string $reason): AllocationRun
    {
        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        return DB::transaction(function () use ($pool, $createdBy, $reason): AllocationRun {
            // Serialise run creation per pool. The unique (pool_id, sequence) and
            // unique supersedes_id indexes back this up at the database level.
            $this->pools->lockForAllocation($pool->id);

            $current = $this->current($pool);
            if ($current !== null && $reason === null) {
                throw AllocationRunRejected::reasonRequired();
            }

            $members = $this->pools->memberWeights($pool->id);
            if ($members === []) {
                throw AllocationRunRejected::noMembers();
            }

            $total = $this->payments->paidTotalForPool($pool->id);
            $result = $this->calculator->split($total, $this->toMemberWeights($members));

            $run = new AllocationRun;
            $run->forceFill([
                'pool_id' => $pool->id,
                'sequence' => $current === null ? 1 : $current->sequence + 1,
                'supersedes_id' => $current?->id,
                'reason' => $reason,
                'total_cents' => $total,
                'snapshot' => [
                    'method' => 'largest_remainder',
                    'total_cents' => $total,
                    'members' => $members,
                ],
                'created_by_user_id' => $createdBy?->id,
            ])->save();

            foreach ($result->all() as $memberId => $amount) {
                $run->lines()->forceCreate([
                    'member_id' => $memberId,
                    'amount_cents' => $amount,
                ]);
            }

            return $run->load('lines');
        });
    }

    /**
     * The run nothing has superseded yet, or null if the pool has no runs.
     */
    public function current(Pool $pool): ?AllocationRun
    {
        return $this->runsOf($pool)->whereDoesntHave('supersededBy')->first();
    }

    /**
     * Every run of the pool, newest first.
     *
     * @return Collection<int, AllocationRun>
     */
    public function history(Pool $pool): Collection
    {
        return $this->runsOf($pool)->get();
    }

    /**
     * Recompute a run from its stored snapshot (not from today's data).
     */
    public function reproduce(AllocationRun $run): AllocationResult
    {
        return $this->calculator->split(
            $run->snapshot['total_cents'],
            array_map(
                fn (array $member): MemberWeight => MemberWeight::fromArray($member),
                $run->snapshot['members'],
            ),
        );
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<AllocationRun>
     */
    private function runsOf(Pool $pool): \Illuminate\Database\Eloquent\Builder
    {
        return AllocationRun::query()
            ->where('pool_id', $pool->id)
            ->with(['lines', 'supersededBy:id,supersedes_id'])
            ->orderByDesc('sequence');
    }

    /**
     * @param  list<array{id: int, name: string, weight: int}>  $members
     * @return list<MemberWeight>
     */
    private function toMemberWeights(array $members): array
    {
        return array_map(
            fn (array $member): MemberWeight => new MemberWeight($member['id'], $member['weight']),
            $members,
        );
    }
}
