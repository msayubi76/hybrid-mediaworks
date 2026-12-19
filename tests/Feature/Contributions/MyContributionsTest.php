<?php

declare(strict_types=1);

namespace Tests\Feature\Contributions;

use App\Models\AllocationLine;
use App\Models\AllocationRun;
use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MyContributionsTest extends TestCase
{
    use RefreshDatabase;

    /** The only keys a contribution row may carry to the browser. */
    private const ROW_KEYS = ['reference', 'pool_name', 'amount_cents', 'date', 'status'];

    /** The only top-level props the page may receive (errors + auth are shared by every page). */
    private const PAGE_KEYS = ['errors', 'auth', 'contributions'];

    private User $fan;

    private User $otherFan;

    private Pool $pool;

    private Member $member;

    private Contribution $ownPaid;

    private Contribution $ownRefunded;

    private Contribution $ownPending;

    private Contribution $othersPaid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fan = User::factory()->create(['email' => 'fan@example.test']);
        $this->otherFan = User::factory()->create(['email' => 'other-fan@example.test']);
        $this->pool = Pool::factory()->create(['name' => 'Harbour Hawks Pool']);
        $this->member = Member::factory()->for($this->pool)->create(['name' => 'Athlete Secretname', 'weight' => 7]);

        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->ownPaid = Contribution::factory()->paid()->for($this->fan)->for($this->pool)->create(['amount_cents' => 2500]);
        Carbon::setTestNow('2026-12-05 10:00:00');
        $this->ownRefunded = Contribution::factory()->refunded()->for($this->fan)->for($this->pool)->create(['amount_cents' => 1000]);
        Carbon::setTestNow('2026-12-07 10:00:00');
        $this->ownPending = Contribution::factory()->for($this->fan)->for($this->pool)->create(['amount_cents' => 700]);
        $this->othersPaid = Contribution::factory()->paid()->for($this->otherFan)->for($this->pool)->create(['amount_cents' => 98765]);
        Carbon::setTestNow();

        // An allocation exists for the pool: its amounts must never reach a fan.
        $run = AllocationRun::factory()->for($this->pool)->create(['total_cents' => 101265]);
        AllocationLine::factory()->for($run, 'run')->for($this->member)->create(['amount_cents' => 101265]);
    }

    // ---------------------------------------------------------------
    // List page
    // ---------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/contributions')->assertRedirect('/login');
    }

    public function test_fan_sees_only_their_own_paid_and_refunded_contributions_newest_first(): void
    {
        $this->actingAs($this->fan)
            ->get('/contributions')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contributions/Index')
                ->has('contributions', 2)
                ->where('contributions.0.reference', $this->ownRefunded->reference)
                ->where('contributions.1.reference', $this->ownPaid->reference)
            );
    }

    public function test_rows_carry_exactly_the_allowed_values(): void
    {
        $this->actingAs($this->fan)
            ->get('/contributions')
            ->assertInertia(fn (Assert $page) => $page
                ->has('contributions.1', fn (Assert $row) => $row
                    ->where('reference', $this->ownPaid->reference)
                    ->where('pool_name', 'Harbour Hawks Pool')
                    ->where('amount_cents', 2500)
                    ->where('date', '2026-12-01')
                    ->where('status', 'paid')
                    // A scoped `has` closure fails if the row has any key not checked above.
                )
                ->where('contributions.0.status', 'refunded')
            );
    }

    public function test_page_props_contain_only_the_allowed_keys(): void
    {
        $page = $this->actingAs($this->fan)->get('/contributions')->viewData('page');

        $this->assertEqualsCanonicalizing(self::PAGE_KEYS, array_keys($page['props']));
        foreach ($page['props']['contributions'] as $row) {
            $this->assertSame(self::ROW_KEYS, array_keys($row));
        }
        $this->assertSame(['name', 'is_admin'], array_keys($page['props']['auth']['user']));
    }

    public function test_nothing_sensitive_reaches_the_browser(): void
    {
        $html = $this->actingAs($this->fan)->get('/contributions')->assertOk()->getContent();

        $this->assertStringNotContainsString('fan@example.test', $html);         // own email
        $this->assertStringNotContainsString('other-fan@example.test', $html);   // other fan
        $this->assertStringNotContainsString($this->othersPaid->reference, $html);
        $this->assertStringNotContainsString('98765', $html);                    // other fan's amount
        $this->assertStringNotContainsString('101265', $html);                   // allocation amount
        $this->assertStringNotContainsString('Athlete Secretname', $html);       // member
        $this->assertStringNotContainsString('"weight"', $html);
        $this->assertStringNotContainsString('"user_id"', $html);
        $this->assertStringNotContainsString('"pool_id"', $html);
        $this->assertStringNotContainsString('"id"', $html);                     // no internal ids
    }

    // ---------------------------------------------------------------
    // Detail page and URL tampering
    // ---------------------------------------------------------------

    public function test_fan_can_open_their_own_contribution(): void
    {
        $this->actingAs($this->fan)
            ->get('/contributions/'.$this->ownPaid->reference)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contributions/Show')
                ->has('contribution', fn (Assert $row) => $row
                    ->where('reference', $this->ownPaid->reference)
                    ->where('pool_name', 'Harbour Hawks Pool')
                    ->where('amount_cents', 2500)
                    ->where('date', '2026-12-01')
                    ->where('status', 'paid')
                )
            );
    }

    public function test_fan_cannot_open_another_fans_contribution_by_changing_the_url(): void
    {
        $this->actingAs($this->fan)
            ->get('/contributions/'.$this->othersPaid->reference)
            ->assertNotFound();
    }

    public function test_internal_numeric_id_in_the_url_does_not_work(): void
    {
        $this->actingAs($this->fan)
            ->get('/contributions/'.$this->ownPaid->id)
            ->assertNotFound();
    }

    public function test_pending_contribution_is_not_shown_on_its_own_page_either(): void
    {
        $this->actingAs($this->fan)
            ->get('/contributions/'.$this->ownPending->reference)
            ->assertNotFound();
    }

    public function test_guest_cannot_open_a_contribution(): void
    {
        $this->get('/contributions/'.$this->ownPaid->reference)->assertRedirect('/login');
    }

    public function test_reference_with_unexpected_characters_is_404(): void
    {
        $this->actingAs($this->fan)->get("/contributions/' OR 1=1 --")->assertNotFound();
    }
}
