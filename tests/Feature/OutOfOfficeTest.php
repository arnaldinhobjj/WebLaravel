<?php

namespace Tests\Feature;

use App\Models\AccessChange;
use App\Models\LeaveRequest;
use App\Models\Timesheet;
use App\Models\User;
use App\Services\Approvals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OutOfOfficeTest extends TestCase
{
    use RefreshDatabase;

    private User $lee;

    private User $pat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 09:00:00');
        $this->lee = User::factory()->withPermissions('leave.view', 'leave.approve', 'people.edit')->create(['name' => 'Lee Manager', 'username' => 'lee']);
        $this->pat = User::factory()->withPermissions('leave.view')->create(['name' => 'Pat Deputy']);
    }

    private function handOver(User $from, User $to, string $since = '2026-12-16', string $until = '2026-12-19'): void
    {
        $this->actingAs($from)->put(route('settings.away', $from), ['away_from' => $since, 'away_until' => $until, 'deputy_id' => $to->id])
            ->assertSessionHasNoErrors();
    }

    public function test_the_deputy_decides_approvals_only_while_the_person_is_away(): void
    {
        $leave = LeaveRequest::factory()->create();

        $this->handOver($this->lee, $this->pat, '2026-12-17');
        $this->assertFalse($this->pat->fresh()->hasPermission('leave.approve'));
        $this->actingAs($this->pat->fresh())->post(route('leave.decide', $leave), ['decision' => 'approve'])->assertForbidden();

        $this->travelTo('2026-12-17 09:00:00');
        $pat = $this->pat->fresh();
        $this->assertTrue($pat->hasPermission('leave.approve'));
        $this->assertFalse($pat->hasPermission('people.edit'));
        $this->assertSame(1, Approvals::count($pat));
        $this->actingAs($pat)->get(route('approvals.index'))->assertOk()->assertSee('You’re deciding approvals for Lee Manager while they’re away, until 19 Dec 2026.');
        $this->post(route('leave.decide', $leave), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $leave->fresh()->status);

        $this->travelTo('2026-12-20 09:00:00');
        $this->assertFalse($this->pat->fresh()->hasPermission('leave.approve'));
        $this->assertTrue(User::whoCan('leave.approve')->contains('id', $this->lee->id));
        $this->assertFalse(User::whoCan('leave.approve')->contains('id', $this->pat->id));
    }

    public function test_a_deputy_cannot_pass_on_what_they_were_handed(): void
    {
        $kim = User::factory()->create();
        $this->handOver($this->lee, $this->pat);
        $this->handOver($this->pat->fresh(), $kim);

        $this->assertTrue($this->pat->fresh()->hasPermission('leave.approve'));
        $this->assertFalse($kim->fresh()->hasPermission('leave.approve'));
    }

    public function test_the_deputy_covers_the_away_managers_team(): void
    {
        $manager = User::factory()->create(['username' => 'mo']);
        $sam = User::factory()->create(['manager_id' => $manager->id]);
        $timesheet = Timesheet::create(['user_id' => $sam->id, 'week_starts_on' => '2026-12-07', 'status' => 'submitted', 'submitted_at' => now()]);

        $this->assertFalse($timesheet->mayBeDecidedBy($this->pat));
        $this->handOver($manager, $this->pat);

        $pat = $this->pat->fresh();
        $this->assertTrue($timesheet->mayBeDecidedBy($pat));
        $this->assertSame([$timesheet->id], Approvals::timesheets($pat)->pluck('id')->all());
    }

    public function test_handing_over_is_checked_logged_and_told_to_the_deputy(): void
    {
        $gone = User::factory()->create();
        $gone->deactivate();

        $this->actingAs($this->lee)->get(route('settings.edit', $this->lee))->assertOk()->assertSee('Hand over my approvals');
        $this->put(route('settings.away', $this->lee), ['away_from' => '2026-12-16', 'away_until' => '2026-12-18', 'deputy_id' => $this->lee->id])->assertSessionHasErrors('deputy_id', null, 'away');
        $this->put(route('settings.away', $this->lee), ['away_from' => '2026-12-16', 'away_until' => '2026-12-18', 'deputy_id' => $gone->id])->assertSessionHasErrors('deputy_id', null, 'away');
        $this->put(route('settings.away', $this->lee), ['away_from' => '2026-12-16', 'away_until' => '2027-04-01', 'deputy_id' => $this->pat->id])->assertSessionHasErrors('away_until', null, 'away');
        $this->put(route('settings.away', $this->lee), ['away_from' => '2026-12-15', 'away_until' => '2026-12-18', 'deputy_id' => $this->pat->id])->assertSessionHasErrors('away_from', null, 'away');

        $this->handOver($this->lee, $this->pat);
        $this->assertSame('Lee Manager handed you their approvals', $this->pat->notifications()->sole()->data['title']);
        $this->assertSame(['set deputy'], AccessChange::pluck('action')->all());
        $this->get(route('settings.edit', $this->lee))->assertSee('Pat Deputy decides your approvals from 16 Dec to 19 Dec 2026.');

        $this->put(route('settings.away', $this->lee), ['clear' => '1'])->assertSessionHas('status', 'You’re no longer marked as away.');
        $this->assertNull($this->lee->fresh()->deputy_id);
        $this->assertFalse($this->pat->fresh()->hasPermission('leave.approve'));
    }

    public function test_only_the_person_sets_their_own_out_of_office(): void
    {
        $this->actingAs($this->pat)->put(route('settings.away', $this->lee), ['away_from' => '2026-12-16', 'away_until' => '2026-12-18', 'deputy_id' => $this->pat->id])->assertForbidden();
        $this->assertNull($this->lee->fresh()->deputy_id);
    }
}
