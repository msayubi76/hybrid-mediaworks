<?php

declare(strict_types=1);

namespace App\Services\Pools;

use App\Models\Member;
use App\Models\Pool;

/**
 * Owns pools and members. Other services must go through this class instead of
 * querying those tables.
 */
final class PoolService
{
    public function find(int $poolId): ?Pool
    {
        return Pool::query()->find($poolId);
    }

    /**
     * Lock the pool row until the surrounding transaction ends, so two allocation
     * runs for the same pool cannot be created at the same time.
     * Must be called inside a DB transaction.
     */
    public function lockForAllocation(int $poolId): void
    {
        Pool::query()->whereKey($poolId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Pool names for the given pool ids.
     *
     * @param  list<int>  $poolIds
     * @return array<int, string> pool id => name
     */
    public function namesByIds(array $poolIds): array
    {
        if ($poolIds === []) {
            return [];
        }

        return Pool::query()
            ->whereIn('id', array_values(array_unique($poolIds)))
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Current members of a pool with their weights, ordered by id.
     *
     * @return list<array{id: int, name: string, weight: int}>
     */
    public function memberWeights(int $poolId): array
    {
        return Member::query()
            ->where('pool_id', $poolId)
            ->orderBy('id')
            ->get(['id', 'name', 'weight'])
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'weight' => $member->weight,
            ])
            ->values()
            ->all();
    }
}
