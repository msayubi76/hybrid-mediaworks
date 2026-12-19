<?php

declare(strict_types=1);

namespace Tests\Feature\Allocation;

use App\Http\Exceptions\InsertOnlyViolation;
use App\Models\AllocationLine;
use App\Models\AllocationRun;
use App\Models\Member;
use App\Models\Pool;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Allocation runs and lines can be inserted, never changed or removed:
 * blocked in the application (models and query builder) and in the database (triggers).
 */
class InsertOnlyAllocationRunTest extends TestCase
{
    use RefreshDatabase;

    private AllocationRun $run;

    private AllocationLine $line;

    protected function setUp(): void
    {
        parent::setUp();

        $pool = Pool::factory()->create();
        $member = Member::factory()->for($pool)->create(['weight' => 1]);

        $this->run = AllocationRun::factory()->for($pool)->create(['total_cents' => 1000]);
        $this->line = AllocationLine::factory()->for($this->run, 'run')->for($member)->create(['amount_cents' => 1000]);
    }

    // ---------------------------------------------------------------
    // Application level: models
    // ---------------------------------------------------------------

    public function test_runs_and_lines_can_be_inserted(): void
    {
        $this->assertDatabaseCount('allocation_runs', 1);
        $this->assertDatabaseCount('allocation_lines', 1);
    }

    public function test_updating_a_run_model_is_blocked(): void
    {
        $this->expectException(InsertOnlyViolation::class);
        $this->run->total_cents = 1;
        $this->run->save();
    }

    public function test_deleting_a_run_model_is_blocked(): void
    {
        $this->expectException(InsertOnlyViolation::class);
        $this->run->delete();
    }

    public function test_updating_a_line_model_is_blocked(): void
    {
        // forceFill: get past the (also empty) $fillable guard to hit the insert-only guard itself.
        $this->expectException(InsertOnlyViolation::class);
        $this->line->forceFill(['amount_cents' => 1])->save();
    }

    public function test_deleting_a_line_model_is_blocked(): void
    {
        $this->expectException(InsertOnlyViolation::class);
        $this->line->delete();
    }

    // ---------------------------------------------------------------
    // Application level: Eloquent query builder (bypasses model events)
    // ---------------------------------------------------------------

    public function test_mass_update_through_eloquent_is_blocked(): void
    {
        $this->expectException(InsertOnlyViolation::class);
        AllocationRun::query()->where('id', $this->run->id)->update(['total_cents' => 1]);
    }

    public function test_mass_delete_through_eloquent_is_blocked(): void
    {
        $this->expectException(InsertOnlyViolation::class);
        AllocationLine::query()->delete();
    }

    public function test_increment_through_eloquent_is_blocked(): void
    {
        $this->expectException(InsertOnlyViolation::class);
        AllocationLine::query()->increment('amount_cents');
    }

    // ---------------------------------------------------------------
    // Database level: triggers catch anything that skips Eloquent
    // ---------------------------------------------------------------

    public function test_raw_update_on_runs_is_rejected_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        DB::table('allocation_runs')->update(['total_cents' => 1]);
    }

    public function test_raw_delete_on_runs_is_rejected_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        DB::table('allocation_runs')->delete();
    }

    public function test_raw_update_on_lines_is_rejected_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        DB::table('allocation_lines')->update(['amount_cents' => 1]);
    }

    public function test_raw_delete_on_lines_is_rejected_by_the_database(): void
    {
        $this->expectException(QueryException::class);
        DB::table('allocation_lines')->delete();
    }

    public function test_data_is_unchanged_after_blocked_attempts(): void
    {
        try {
            DB::table('allocation_lines')->update(['amount_cents' => 1]);
        } catch (QueryException) {
            // expected
        }

        $this->assertSame(1000, $this->line->fresh()->amount_cents);
        $this->assertSame(1000, $this->run->fresh()->total_cents);
    }

    // ---------------------------------------------------------------
    // Structural guarantees
    // ---------------------------------------------------------------

    public function test_a_run_can_be_superseded_only_once(): void
    {
        AllocationRun::factory()->for($this->run->pool)->create([
            'sequence' => 2, 'supersedes_id' => $this->run->id, 'reason' => 'first correction',
        ]);

        $this->expectException(QueryException::class);
        AllocationRun::factory()->for($this->run->pool)->create([
            'sequence' => 3, 'supersedes_id' => $this->run->id, 'reason' => 'competing correction',
        ]);
    }

    public function test_sequence_is_unique_per_pool(): void
    {
        $this->expectException(QueryException::class);
        AllocationRun::factory()->for($this->run->pool)->create(['sequence' => $this->run->sequence]);
    }

    public function test_pool_with_runs_cannot_be_deleted(): void
    {
        $this->expectException(QueryException::class);
        DB::table('pools')->where('id', $this->run->pool_id)->delete();
    }
}
