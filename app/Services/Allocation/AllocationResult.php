<?php

declare(strict_types=1);

namespace App\Services\Allocation;

use OutOfBoundsException;

/**
 * The output of an allocation: member id => amount in cents, ordered by member id.
 */
final readonly class AllocationResult
{
    /**
     * @param  array<int, int>  $amounts  member id => cents
     */
    public function __construct(private array $amounts) {}

    /**
     * @return array<int, int> member id => cents, ordered by member id
     */
    public function all(): array
    {
        return $this->amounts;
    }

    public function amountFor(int $memberId): int
    {
        if (! array_key_exists($memberId, $this->amounts)) {
            throw new OutOfBoundsException("Member {$memberId} is not part of this allocation.");
        }

        return $this->amounts[$memberId];
    }

    public function total(): int
    {
        return array_sum($this->amounts);
    }

    public function isEmpty(): bool
    {
        return $this->amounts === [];
    }
}
