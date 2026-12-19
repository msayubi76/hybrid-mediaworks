<?php

declare(strict_types=1);

namespace App\Services\Allocation;

use InvalidArgumentException;

/**
 * Thrown when the allocation input breaks a rule (negative amounts or weights,
 * non-integer values, duplicate ids, values too large to compute exactly).
 */
final class InvalidAllocationInput extends InvalidArgumentException
{
    public static function negativeTotal(int $totalCents): self
    {
        return new self("Total must not be negative, got {$totalCents} cents.");
    }

    public static function negativeWeight(int $memberId, int $weight): self
    {
        return new self("Weight for member {$memberId} must not be negative, got {$weight}.");
    }

    public static function duplicateMember(int $memberId): self
    {
        return new self("Member {$memberId} appears more than once.");
    }

    public static function invalidField(string $field, string $reason): self
    {
        return new self("Invalid member {$field}: {$reason}.");
    }

    public static function tooLarge(): self
    {
        return new self('Total and weights are too large to split exactly.');
    }
}
