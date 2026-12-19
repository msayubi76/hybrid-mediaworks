<?php

declare(strict_types=1);

namespace Tests\Unit\Allocation;

use App\Services\Allocation\AllocationCalculator;
use App\Services\Allocation\InvalidAllocationInput;
use App\Services\Allocation\MemberWeight;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests: no Laravel, no database. The calculator is plain PHP.
 */
class AllocationCalculatorTest extends TestCase
{
    private AllocationCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new AllocationCalculator;
    }

    /**
     * @param  list<array{int, int|null}>  $members  [id, weight] pairs
     * @return list<MemberWeight>
     */
    private static function members(array $members): array
    {
        return array_map(
            fn (array $m): MemberWeight => new MemberWeight($m[0], $m[1]),
            $members,
        );
    }

    // ---------------------------------------------------------------
    // The four examples from the assignment
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{int, list<array{int, int|null}>, array<int, int>}>
     */
    public static function assignmentExamples(): array
    {
        return [
            'weights 1,1,2' => [10000, [[1, 1], [2, 1], [3, 2]], [1 => 2500, 2 => 2500, 3 => 5000]],
            'weights 1,1,1' => [10000, [[1, 1], [2, 1], [3, 1]], [1 => 3334, 2 => 3333, 3 => 3333]],
            'all zero weights' => [100, [[1, 0], [2, 0], [3, 0]], [1 => 34, 2 => 33, 3 => 33]],
            'one cent, ids 5 and 9' => [1, [[5, 1], [9, 1]], [5 => 1, 9 => 0]],
        ];
    }

    /**
     * @param  list<array{int, int|null}>  $members
     * @param  array<int, int>  $expected
     */
    #[DataProvider('assignmentExamples')]
    public function test_assignment_examples(int $total, array $members, array $expected): void
    {
        $result = $this->calculator->split($total, self::members($members));

        $this->assertSame($expected, $result->all());
    }

    // ---------------------------------------------------------------
    // Rounding / leftover rule
    // ---------------------------------------------------------------

    public function test_leftover_goes_to_largest_remainder_not_lowest_id(): void
    {
        // 10 * 1 / 3 = 3 rem 1 ; 10 * 2 / 3 = 6 rem 2 -> leftover cent goes to id 2.
        $result = $this->calculator->split(10, self::members([[1, 1], [2, 2]]));

        $this->assertSame([1 => 3, 2 => 7], $result->all());
    }

    public function test_ties_are_broken_by_lowest_id_not_input_position(): void
    {
        // Same as example 4 but listed in reverse order.
        $result = $this->calculator->split(1, self::members([[9, 1], [5, 1]]));

        $this->assertSame([5 => 1, 9 => 0], $result->all());
    }

    public function test_several_leftover_cents_are_handed_out_one_each(): void
    {
        // 7 / 4 = 1 rem 3 for everyone -> 3 leftover cents, all remainders tie,
        // so ids 1, 2, 3 (lowest) get one extra cent each.
        $result = $this->calculator->split(7, self::members([[4, 1], [3, 1], [2, 1], [1, 1]]));

        $this->assertSame([1 => 2, 2 => 2, 3 => 2, 4 => 1], $result->all());
    }

    public function test_input_order_does_not_change_the_result(): void
    {
        $members = [[1, 3], [2, 7], [3, 7], [4, 0], [5, 11]];
        $expected = $this->calculator->split(9999, self::members($members))->all();

        mt_srand(42);
        for ($i = 0; $i < 20; $i++) {
            shuffle($members);
            $this->assertSame($expected, $this->calculator->split(9999, self::members($members))->all());
        }
    }

    public function test_result_is_ordered_by_member_id(): void
    {
        $result = $this->calculator->split(100, self::members([[30, 1], [10, 1], [20, 1]]));

        $this->assertSame([10, 20, 30], array_keys($result->all()));
    }

    // ---------------------------------------------------------------
    // Zero / missing weights
    // ---------------------------------------------------------------

    public function test_all_weights_missing_splits_equally(): void
    {
        $result = $this->calculator->split(100, self::members([[1, null], [2, null], [3, null]]));

        $this->assertSame([1 => 34, 2 => 33, 3 => 33], $result->all());
    }

    public function test_mix_of_zero_and_missing_weights_splits_equally(): void
    {
        $result = $this->calculator->split(10, self::members([[1, 0], [2, null]]));

        $this->assertSame([1 => 5, 2 => 5], $result->all());
    }

    public function test_missing_weight_counts_as_zero_when_others_have_weight(): void
    {
        $result = $this->calculator->split(300, self::members([[1, 2], [2, null], [3, 1]]));

        $this->assertSame([1 => 200, 2 => 0, 3 => 100], $result->all());
    }

    public function test_zero_weight_member_gets_nothing_when_others_have_weight(): void
    {
        $result = $this->calculator->split(101, self::members([[1, 1], [2, 0], [3, 1]]));

        $this->assertSame([1 => 51, 2 => 0, 3 => 50], $result->all());
    }

    // ---------------------------------------------------------------
    // Edge cases
    // ---------------------------------------------------------------

    public function test_no_members_returns_empty_result(): void
    {
        $result = $this->calculator->split(10000, []);

        $this->assertSame([], $result->all());
        $this->assertTrue($result->isEmpty());
        $this->assertSame(0, $result->total());
    }

    public function test_single_member_gets_everything(): void
    {
        $result = $this->calculator->split(12345, self::members([[7, 3]]));

        $this->assertSame([7 => 12345], $result->all());
    }

    public function test_zero_total_gives_everyone_zero(): void
    {
        $result = $this->calculator->split(0, self::members([[1, 1], [2, 5]]));

        $this->assertSame([1 => 0, 2 => 0], $result->all());
    }

    public function test_large_amounts_stay_exact(): void
    {
        // 10 billion cents split 1:2 -> no float precision loss.
        $result = $this->calculator->split(10_000_000_000, self::members([[1, 1], [2, 2]]));

        $this->assertSame([1 => 3_333_333_333, 2 => 6_666_666_667], $result->all());
    }

    // ---------------------------------------------------------------
    // Result object
    // ---------------------------------------------------------------

    public function test_result_exposes_amount_for_member_and_total(): void
    {
        $result = $this->calculator->split(10000, self::members([[1, 1], [2, 1], [3, 2]]));

        $this->assertSame(5000, $result->amountFor(3));
        $this->assertSame(10000, $result->total());
        $this->assertFalse($result->isEmpty());
    }

    public function test_amount_for_unknown_member_throws(): void
    {
        $result = $this->calculator->split(100, self::members([[1, 1]]));

        $this->expectException(\OutOfBoundsException::class);
        $result->amountFor(999);
    }

    // ---------------------------------------------------------------
    // Validation
    // ---------------------------------------------------------------

    public function test_negative_total_is_rejected(): void
    {
        $this->expectException(InvalidAllocationInput::class);
        $this->calculator->split(-1, self::members([[1, 1]]));
    }

    public function test_negative_total_is_rejected_even_without_members(): void
    {
        $this->expectException(InvalidAllocationInput::class);
        $this->calculator->split(-1, []);
    }

    public function test_negative_weight_is_rejected(): void
    {
        $this->expectException(InvalidAllocationInput::class);
        new MemberWeight(1, -1);
    }

    public function test_duplicate_member_ids_are_rejected(): void
    {
        $this->expectException(InvalidAllocationInput::class);
        $this->calculator->split(100, self::members([[1, 1], [1, 2]]));
    }

    public function test_overflowing_total_times_weight_is_rejected(): void
    {
        $this->expectException(InvalidAllocationInput::class);
        $this->calculator->split(PHP_INT_MAX, self::members([[1, 2], [2, 1]]));
    }

    public function test_overflowing_weight_sum_is_rejected(): void
    {
        $this->expectException(InvalidAllocationInput::class);
        $this->calculator->split(1, self::members([[1, PHP_INT_MAX], [2, 1]]));
    }

    // ---------------------------------------------------------------
    // Raw input (e.g. decoded JSON / DB rows) goes through MemberWeight::fromArray
    // ---------------------------------------------------------------

    public function test_from_array_builds_member_weight(): void
    {
        $member = MemberWeight::fromArray(['id' => 3, 'weight' => 2]);

        $this->assertSame(3, $member->id);
        $this->assertSame(2, $member->weight);
    }

    public function test_from_array_treats_missing_weight_as_null(): void
    {
        $this->assertNull(MemberWeight::fromArray(['id' => 3])->weight);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidRawMembers(): array
    {
        return [
            'decimal weight' => [['id' => 1, 'weight' => 1.5]],
            'whole-number float weight' => [['id' => 1, 'weight' => 2.0]],
            'string weight' => [['id' => 1, 'weight' => '2']],
            'negative weight' => [['id' => 1, 'weight' => -3]],
            'missing id' => [['weight' => 1]],
            'string id' => [['id' => '1', 'weight' => 1]],
            'float id' => [['id' => 1.0, 'weight' => 1]],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    #[DataProvider('invalidRawMembers')]
    public function test_from_array_rejects_invalid_input(array $raw): void
    {
        $this->expectException(InvalidAllocationInput::class);
        MemberWeight::fromArray($raw);
    }

    // ---------------------------------------------------------------
    // Invariants over many random inputs
    // ---------------------------------------------------------------

    public function test_invariants_hold_for_random_inputs(): void
    {
        mt_srand(20261219); // fixed seed: failures are reproducible

        for ($run = 0; $run < 500; $run++) {
            $total = mt_rand(0, 10_000_000);
            $count = mt_rand(1, 12);
            $ids = array_slice(array_unique(array_map(fn () => mt_rand(1, 1000), range(1, $count * 2))), 0, $count);
            $members = array_map(
                fn (int $id): MemberWeight => new MemberWeight($id, mt_rand(0, 4) === 0 ? 0 : mt_rand(1, 1000)),
                $ids,
            );

            $result = $this->calculator->split($total, $members);
            $amounts = $result->all();

            // Parts add up exactly to the total.
            $this->assertSame($total, array_sum($amounts), "run {$run}: sum mismatch");

            // Every member present, every amount a non-negative int.
            $this->assertCount(count($members), $amounts, "run {$run}: member count");
            foreach ($amounts as $amount) {
                $this->assertIsInt($amount);
                $this->assertGreaterThanOrEqual(0, $amount);
            }

            // Each part is the exact share rounded down or up by at most one cent:
            // |amount * sumW - total * w| < sumW  (integer-only check).
            $weights = [];
            foreach ($members as $m) {
                $weights[$m->id] = $m->weight ?? 0;
            }
            $sumW = array_sum($weights);
            if ($sumW === 0) {
                $weights = array_map(fn () => 1, $weights);
                $sumW = count($weights);
            }
            foreach ($amounts as $id => $amount) {
                $diff = abs($amount * $sumW - $total * $weights[$id]);
                $this->assertLessThan($sumW, $diff, "run {$run}: member {$id} off by more than one cent");
            }

            // Deterministic: same input, same output.
            $this->assertSame($amounts, $this->calculator->split($total, $members)->all());
        }
    }
}
