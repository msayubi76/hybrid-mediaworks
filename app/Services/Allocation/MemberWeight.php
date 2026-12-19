<?php

declare(strict_types=1);

namespace App\Services\Allocation;

/**
 * One member's input to an allocation: its id and its weight.
 * A null weight means "missing" and counts as 0.
 */
final readonly class MemberWeight
{
    public function __construct(
        public int $id,
        public ?int $weight,
    ) {
        if ($weight !== null && $weight < 0) {
            throw InvalidAllocationInput::negativeWeight($id, $weight);
        }
    }

    /**
     * Build from untrusted raw data (decoded JSON, snapshot arrays).
     * Only real integers are accepted: no floats (1.5 or 2.0) and no numeric strings.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): self
    {
        $id = $raw['id'] ?? null;
        if (! is_int($id)) {
            throw InvalidAllocationInput::invalidField('id', 'must be an integer');
        }

        $weight = $raw['weight'] ?? null;
        if ($weight !== null && ! is_int($weight)) {
            throw InvalidAllocationInput::invalidField('weight', 'must be an integer or missing');
        }

        return new self($id, $weight);
    }
}
