<?php

declare(strict_types=1);

namespace Tests\Feature\Allocation;

use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AllocationRunEndpointTest extends TestCase
{
    use RefreshDatabase;

    private Pool $pool;

    private User $admin;

    private User $fan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->fan = User::factory()->create();

        $this->pool = Pool::factory()->create();
        Member::factory()->for($this->pool)->create(['weight' => 1]);
        Member::factory()->for($this->pool)->create(['weight' => 3]);
        Contribution::factory()->paid()->for($this->pool)->create(['amount_cents' => 1000]);
    }

    private function url(?Pool $pool = null): string
    {
        return "/admin/pools/".($pool ?? $this->pool)->id.'/allocation-runs';
    }

    public function test_admin_can_create_a_run(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->url())
            ->assertCreated()
            ->assertJsonPath('data.sequence', 1)
            ->assertJsonPath('data.total_cents', 1000)
            ->assertJsonCount(2, 'data.lines');

        $this->assertDatabaseCount('allocation_runs', 1);
    }

    public function test_fan_cannot_create_a_run(): void
    {
        $this->actingAs($this->fan)->postJson($this->url())->assertForbidden();

        $this->assertDatabaseCount('allocation_runs', 0);
    }

    public function test_guest_cannot_create_a_run(): void
    {
        $this->post($this->url())->assertRedirect('/login');

        $this->assertDatabaseCount('allocation_runs', 0);
    }

    public function test_correction_without_reason_is_rejected(): void
    {
        $this->actingAs($this->admin)->postJson($this->url())->assertCreated();

        $this->actingAs($this->admin)->postJson($this->url())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertDatabaseCount('allocation_runs', 1);
    }

    public function test_reason_is_validated(): void
    {
        $this->actingAs($this->admin)
            ->postJson($this->url(), ['reason' => str_repeat('x', 501)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->actingAs($this->admin)
            ->postJson($this->url(), ['reason' => ['not', 'a', 'string']])
            ->assertUnprocessable();
    }

    public function test_admin_sees_current_run_and_full_history(): void
    {
        $first = $this->actingAs($this->admin)->postJson($this->url())->json('data.id');
        $second = $this->actingAs($this->admin)->postJson($this->url(), ['reason' => 'recount'])->json('data.id');

        $this->actingAs($this->admin)
            ->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('pool.name', $this->pool->name)
            ->assertJsonPath('current.id', $second)
            ->assertJsonPath('current.supersedes_id', $first)
            ->assertJsonPath('current.superseded_by_id', null)
            ->assertJsonPath('current.is_superseded', false)
            ->assertJsonPath('history.0.id', $second)
            ->assertJsonPath('history.1.id', $first)
            ->assertJsonPath('history.1.is_superseded', true)
            ->assertJsonPath('history.1.superseded_by_id', $second)
            ->assertJsonStructure([
                'pool' => ['id', 'name'],
                'current' => ['id', 'sequence', 'total_cents', 'reason', 'supersedes_id', 'superseded_by_id',
                    'is_superseded', 'created_at', 'snapshot', 'lines' => [['member_id', 'member_name', 'amount_cents']]],
                'history',
            ]);
    }

    public function test_pool_without_runs_has_no_current_run(): void
    {
        $this->actingAs($this->admin)
            ->getJson($this->url())
            ->assertOk()
            ->assertJsonPath('current', null)
            ->assertJsonPath('history', []);
    }

    public function test_fan_cannot_view_runs(): void
    {
        $this->actingAs($this->fan)->getJson($this->url())->assertForbidden();
    }

    public function test_unknown_pool_is_404(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/pools/999999/allocation-runs')->assertNotFound();
    }

    public function test_history_command_shows_current_run_and_history(): void
    {
        $this->actingAs($this->admin)->postJson($this->url());
        $this->actingAs($this->admin)->postJson($this->url(), ['reason' => 'recount']);

        $this->artisan('allocation:history', ['pool' => $this->pool->id])
            ->expectsOutputToContain('Current run: #2')
            ->expectsOutputToContain('recount')
            ->assertSuccessful();
    }

    public function test_run_command_creates_a_run(): void
    {
        $this->artisan('allocation:run', ['pool' => $this->pool->id])
            ->expectsOutputToContain('Created run #1')
            ->assertSuccessful();

        $this->assertDatabaseCount('allocation_runs', 1);
    }

    public function test_commands_fail_for_unknown_pool(): void
    {
        $this->artisan('allocation:history', ['pool' => 999999])->assertFailed();
        $this->artisan('allocation:run', ['pool' => 999999])->assertFailed();
    }
}
