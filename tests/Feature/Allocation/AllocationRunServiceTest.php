<?php

declare(strict_types=1);

namespace Tests\Feature\Allocation;

use App\Enums\ContributionStatus;
use App\Models\AllocationRun;
use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use App\Services\Allocation\AllocationRunRejected;
use App\Services\Allocation\AllocationRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllocationRunServiceTest extends TestCase
{
    use RefreshDatabase;

    private AllocationRunService $service;

    private Pool $pool;

    private User $admin;

    /** @var array<string, Member> */
    private array $members;

    private Contribution $paid4000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AllocationRunService::class);
        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();

        $this->pool = Pool::factory()->create();
        $this->members = [
            'a' => Member::factory()->for($this->pool)->create(['weight' => 1]),
            'b' => Member::factory()->for($this->pool)->create(['weight' => 1]),
            'c' => Member::factory()->for($this->pool)->create(['weight' => 2]),
        ];

        Contribution::factory()->paid()->for($this->pool)->create(['amount_cents' => 6000]);
        $this->paid4000 = Contribution::factory()->paid()->for($this->pool)->create(['amount_cents' => 4000]);
        Contribution::factory()->for($this->pool)->create(['amount_cents' => 5000]); // pending
        Contribution::factory()->refunded()->for($this->pool)->create(['amount_cents' => 3000]);
        Contribution::factory()->paid()->create(['amount_cents' => 9999]); // another pool
    }

    /**
     * @return array<int, int> member id => cents
     */
    private function linesOf(AllocationRun $run): array
    {
        return $run->lines()->orderBy('member_id')->pluck('amount_cents', 'member_id')->all();
    }

    public function test_first_run_splits_only_paid_contributions_of_the_pool(): void
    {
        $run = $this->service->create($this->pool, $this->admin, null);

        $this->assertSame(10000, $run->total_cents);
        $this->assertSame(1, $run->sequence);
        $this->assertNull($run->supersedes_id);
        $this->assertSame($this->admin->id, $run->created_by_user_id);
        $this->assertSame([
            $this->members['a']->id => 2500,
            $this->members['b']->id => 2500,
            $this->members['c']->id => 5000,
        ], $this->linesOf($run));
    }

    public function test_run_stores_a_snapshot_of_its_inputs(): void
    {
        $run = $this->service->create($this->pool, $this->admin, null);

        $this->assertSame(10000, $run->snapshot['total_cents']);
        $this->assertSame('largest_remainder', $run->snapshot['method']);
        $this->assertSame([
            ['id' => $this->members['a']->id, 'name' => $this->members['a']->name, 'weight' => 1],
            ['id' => $this->members['b']->id, 'name' => $this->members['b']->name, 'weight' => 1],
            ['id' => $this->members['c']->id, 'name' => $this->members['c']->name, 'weight' => 2],
        ], $run->snapshot['members']);
    }

    public function test_run_can_be_reproduced_from_its_snapshot_even_after_weights_change(): void
    {
        $run = $this->service->create($this->pool, $this->admin, null);

        $this->members['a']->update(['weight' => 50]);

        $this->assertSame($this->linesOf($run), $this->service->reproduce($run)->all());
    }

    public function test_correction_creates_a_new_run_that_supersedes_the_previous(): void
    {
        $first = $this->service->create($this->pool, $this->admin, null);

        // A contribution is refunded after the period closed.
        $this->paid4000->forceFill(['status' => ContributionStatus::Refunded, 'refunded_at' => now()])->save();

        $second = $this->service->create($this->pool, $this->admin, 'Contribution refunded after close');

        $this->assertSame(6000, $second->total_cents);
        $this->assertSame(2, $second->sequence);
        $this->assertSame($first->id, $second->supersedes_id);
        $this->assertSame('Contribution refunded after close', $second->reason);

        // The previous run stays on file, unchanged, and is reported superseded.
        $first->refresh();
        $this->assertSame(10000, $first->total_cents);
        $this->assertSame($second->id, $first->supersededBy?->id);
        $this->assertSame($second->id, $this->service->current($this->pool)?->id);
    }

    public function test_correction_requires_a_reason(): void
    {
        $this->service->create($this->pool, $this->admin, null);

        try {
            $this->service->create($this->pool, $this->admin, '   ');
            $this->fail('Expected AllocationRunRejected');
        } catch (AllocationRunRejected) {
            $this->assertDatabaseCount('allocation_runs', 1);
        }
    }

    public function test_pool_without_members_is_rejected_and_nothing_is_stored(): void
    {
        $empty = Pool::factory()->create();
        Contribution::factory()->paid()->for($empty)->create(['amount_cents' => 500]);

        try {
            $this->service->create($empty, $this->admin, null);
            $this->fail('Expected AllocationRunRejected');
        } catch (AllocationRunRejected) {
            $this->assertDatabaseCount('allocation_runs', 0);
            $this->assertDatabaseCount('allocation_lines', 0);
        }
    }

    public function test_pool_with_no_paid_money_gets_a_zero_run(): void
    {
        $pool = Pool::factory()->create();
        Member::factory()->for($pool)->count(2)->create();

        $run = $this->service->create($pool, $this->admin, null);

        $this->assertSame(0, $run->total_cents);
        $this->assertSame([0, 0], array_values($this->linesOf($run)));
    }

    public function test_current_and_history(): void
    {
        $this->assertNull($this->service->current($this->pool));
        $this->assertSame([], $this->service->history($this->pool)->all());

        $first = $this->service->create($this->pool, $this->admin, null);
        $second = $this->service->create($this->pool, $this->admin, 'recount');
        $third = $this->service->create($this->pool, $this->admin, 'recount again');

        $this->assertSame($third->id, $this->service->current($this->pool)?->id);
        $this->assertSame(
            [$third->id, $second->id, $first->id],
            $this->service->history($this->pool)->pluck('id')->all(),
        );
    }

    public function test_runs_of_different_pools_are_independent(): void
    {
        $other = Pool::factory()->create();
        Member::factory()->for($other)->create();

        $this->service->create($this->pool, $this->admin, null);
        $otherRun = $this->service->create($other, $this->admin, null); // no reason needed: first run of that pool

        $this->assertSame(1, $otherRun->sequence);
        $this->assertNull($otherRun->supersedes_id);
    }
}
