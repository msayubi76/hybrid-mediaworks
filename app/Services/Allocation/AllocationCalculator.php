<?php

declare(strict_types=1);

namespace App\Services\Allocation;

/**
 * Splits an amount of cents between members by weight.
 *
 * Method: largest remainder (Hamilton).
 *   1. Each member gets floor(total * weight / sumOfWeights) cents.
 *   2. The cents left over (always fewer than the number of members) go one each
 *      to the members with the largest remainders; ties go to the lowest member id.
 *
 * Everything is integer arithmetic (intdiv and %). No floats are ever used, so
 * the parts always add up exactly to the total and the same input always gives
 * the same output.
 */
final class AllocationCalculator
{
    /**
     * @param  list<MemberWeight>  $members
     *
     * @throws InvalidAllocationInput
     */
    public function split(int $totalCents, array $members): AllocationResult
    {
        if ($totalCents < 0) {
            throw InvalidAllocationInput::negativeTotal($totalCents);
        }

        if ($members === []) {
            return new AllocationResult([]);
        }

        $weights = $this->weightsById($members);
        $sumOfWeights = $this->sum($weights);

        // All weights 0 or missing: split equally by giving everyone weight 1.
        if ($sumOfWeights === 0) {
            $weights = array_fill_keys(array_keys($weights), 1);
            $sumOfWeights = count($weights);
        }

        $amounts = [];
        $remainders = [];
        foreach ($weights as $id => $weight) {
            $numerator = $this->multiply($totalCents, $weight);
            $amounts[$id] = intdiv($numerator, $sumOfWeights);
            $remainders[$id] = $numerator % $sumOfWeights;
        }

        $leftover = $totalCents - array_sum($amounts);

        foreach ($this->idsByLargestRemainder($remainders) as $id) {
            if ($leftover === 0) {
                break;
            }
            $amounts[$id]++;
            $leftover--;
        }

        ksort($amounts);

        return new AllocationResult($amounts);
    }

    /**
     * @param  list<MemberWeight>  $members
     * @return array<int, int> member id => weight (missing weight = 0)
     */
    private function weightsById(array $members): array
    {
        $weights = [];
        foreach ($members as $member) {
            if (array_key_exists($member->id, $weights)) {
                throw InvalidAllocationInput::duplicateMember($member->id);
            }
            $weights[$member->id] = $member->weight ?? 0;
        }

        return $weights;
    }

    /**
     * Sum weights, refusing to overflow PHP_INT_MAX (which would silently become a float).
     *
     * @param  array<int, int>  $weights
     */
    private function sum(array $weights): int
    {
        $sum = 0;
        foreach ($weights as $weight) {
            if ($weight > PHP_INT_MAX - $sum) {
                throw InvalidAllocationInput::tooLarge();
            }
            $sum += $weight;
        }

        return $sum;
    }

    /**
     * Multiply two non-negative ints, refusing to overflow PHP_INT_MAX.
     */
    private function multiply(int $a, int $b): int
    {
        if ($b !== 0 && $a > intdiv(PHP_INT_MAX, $b)) {
            throw InvalidAllocationInput::tooLarge();
        }

        return $a * $b;
    }

    /**
     * Member ids ordered by remainder (largest first), then by id (lowest first).
     *
     * @param  array<int, int>  $remainders  member id => remainder
     * @return list<int>
     */
    private function idsByLargestRemainder(array $remainders): array
    {
        $ids = array_keys($remainders);

        usort($ids, fn (int $a, int $b): int => [$remainders[$b], $a] <=> [$remainders[$a], $b]);

        return $ids;
    }
}
