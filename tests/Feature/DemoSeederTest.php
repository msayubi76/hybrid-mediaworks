<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContributionStatus;
use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_the_demo_data_the_brief_asks_for(): void
    {
        $this->seed();

        $this->assertSame(1, Pool::count());
        $this->assertSame([1, 1, 2], Member::orderBy('id')->pluck('weight')->all());
        $this->assertSame(2, User::where('is_admin', false)->count()); // two fans
        $this->assertSame(1, User::where('is_admin', true)->count());
        $this->assertSame(5, Contribution::count());
        $this->assertSame(6500, (int) Contribution::where('status', ContributionStatus::Paid)->sum('amount_cents'));
    }

    public function test_demo_accounts_can_log_in(): void
    {
        $this->seed();

        $this->post('/login', ['email' => 'alice@teampool.test', 'password' => 'password'])
            ->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_seeded_data_works_end_to_end(): void
    {
        $this->seed();
        $admin = User::where('is_admin', true)->firstOrFail();
        $alice = User::where('email', 'alice@teampool.test')->firstOrFail();

        // Alice sees her paid + refunded contributions, not the pending one or Bob's.
        $this->actingAs($alice)->get('/contributions')->assertOk()
            ->assertInertia(fn ($page) => $page->has('contributions', 2));

        // Admin can allocate the 65.00 paid into the pool: 16.25 / 16.25 / 32.50.
        $this->actingAs($admin)
            ->postJson('/admin/pools/'.Pool::firstOrFail()->id.'/allocation-runs')
            ->assertCreated()
            ->assertJsonPath('data.total_cents', 6500)
            ->assertJsonPath('data.lines.0.amount_cents', 1625)
            ->assertJsonPath('data.lines.1.amount_cents', 1625)
            ->assertJsonPath('data.lines.2.amount_cents', 3250);
    }
}
