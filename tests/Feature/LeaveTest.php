<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveTest extends TestCase
{
    use RefreshDatabase;

    public function test_leave_is_asked_for_within_the_allowance_and_checked_against_shifts(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $tom = User::factory()->withPermissions('leave.view')->create(['name' => 'Tom Achebe']);
        LeaveRequest::factory()->approved()->create(['user_id' => $tom->id, 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-24', 'days' => 18]);
        Shift::factory()->create(['user_id' => $tom->id, 'starts_at' => '2026-12-15 06:00', 'ends_at' => '2026-12-15 14:00']);

        $this->actingAs($tom)->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-18', 'reason' => 'Family wedding'])
            ->assertSessionHas('status', 'Asked for 5 days off. You have 1 shift then; whoever approves it will see it.');
        $this->assertSame([5, 'pending'], [LeaveRequest::latest('id')->first()->days, LeaveRequest::latest('id')->first()->status]);

        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-17', 'ends_on' => '2026-12-17'])->assertSessionHasErrors(['starts_on' => 'You already asked for Mon 14 – Fri 18 Dec 2026.']);
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-11', 'ends_on' => '2026-12-14'])->assertSessionHasErrors(['starts_on' => 'You already asked for Mon 14 – Fri 18 Dec 2026.']);
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-19', 'ends_on' => '2026-12-20'])->assertSessionHasErrors(['starts_on' => 'Those days are a weekend.']);
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-01'])->assertSessionHasErrors('starts_on');
        $this->post(route('leave.store'), ['type' => 'sick', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-01'])->assertSessionHasNoErrors();
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-23'])->assertSessionHasErrors(['ends_on' => 'That makes 26 of your 25 days for 2026.']);

        $this->get(route('leave.index'))->assertSee('23 of 25 days')->assertSee('Mon 14 – Fri 18 Dec 2026')->assertDontSee('To approve');
        $this->get(route('approvals.index'))->assertForbidden();

        // Over New Year, each year's working days count towards that year.
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-24', 'ends_on' => '2027-01-05'])->assertSessionHasErrors(['ends_on' => 'That makes 29 of your 25 days for 2026.']);
        $this->post(route('leave.store'), ['type' => 'annual', 'starts_on' => '2026-12-31', 'ends_on' => '2027-01-08'])->assertSessionHasNoErrors();
        $this->assertSame([24, 6], [LeaveRequest::annualDaysTaken($tom, 2026), LeaveRequest::annualDaysTaken($tom, 2027)]);
    }

    public function test_someone_else_decides_and_approved_leave_shows_who_is_away(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $manager = User::factory()->withPermissions('leave.view', 'leave.approve')->create(['name' => 'Alex Morgan']);
        $tom = User::factory()->withPermissions('leave.view')->create(['name' => 'Tom Achebe']);
        $leave = LeaveRequest::factory()->create(['user_id' => $tom->id, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15', 'days' => 2]);
        $own = LeaveRequest::factory()->create(['user_id' => $manager->id, 'starts_on' => '2026-12-21', 'ends_on' => '2026-12-21', 'days' => 1]);
        Shift::factory()->create(['user_id' => $tom->id, 'starts_at' => '2026-12-15 06:00', 'ends_at' => '2026-12-15 14:00']);

        $this->actingAs($manager)->get(route('leave.index'))->assertSee('Tom Achebe')->assertSee('1 shift to cover: Tue 15 Dec 06:00–14:00');
        $this->get(route('approvals.index'))->assertSee('Tom Achebe')->assertDontSee('Mon 21 Dec');
        $this->post(route('leave.decide', $own), ['decision' => 'approve'])->assertForbidden();
        $this->post(route('leave.decide', $leave), ['decision' => 'decline'])->assertSessionHasErrors(['decision_note' => 'Say why, so they can ask for other days.']);
        $this->post(route('leave.decide', $leave), ['decision' => 'approve'])->assertSessionHas('status', 'Approved Tom Achebe’s leave for Mon 14 – Tue 15 Dec 2026.');
        $this->assertSame(['approved', $manager->id], [$leave->fresh()->status, $leave->fresh()->decided_by_id]);
        $this->assertSame('Your leave was approved: Mon 14 – Tue 15 Dec 2026', $tom->notifications->sole()->data['title']);

        $this->get(route('leave.index', ['tab' => 'away']))->assertSee('Tom Achebe');
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertSee('Away: Tom Achebe');
        $this->actingAs($tom)->get(route('calendar.index', ['month' => '2026-12']))->assertSee('On leave');

        $this->post(route('leave.cancel', $leave))->assertSessionHas('status', 'Cancelled your leave for Mon 14 – Tue 15 Dec 2026.');
        $this->post(route('leave.cancel', $own))->assertForbidden();
    }

    public function test_approvers_see_everyones_balances_and_export_them(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $manager = User::factory()->withPermissions('leave.view', 'leave.approve')->create(['name' => 'Alex Morgan']);
        $tom = User::factory()->withPermissions('leave.view')->create(['name' => 'Tom Achebe']);
        LeaveRequest::factory()->create(['user_id' => $tom->id, 'status' => 'approved', 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-05', 'days' => 5]);
        LeaveRequest::factory()->create(['user_id' => $tom->id, 'status' => 'pending', 'starts_on' => '2026-12-30', 'ends_on' => '2027-01-05', 'days' => 5]);
        LeaveRequest::factory()->create(['user_id' => $tom->id, 'status' => 'declined', 'starts_on' => '2026-08-03', 'ends_on' => '2026-08-07', 'days' => 5]);
        LeaveRequest::factory()->create(['user_id' => $tom->id, 'type' => 'sick', 'status' => 'approved', 'starts_on' => '2026-03-02', 'ends_on' => '2026-03-03', 'days' => 2]);

        $this->actingAs($tom)->get(route('leave.balances'))->assertForbidden();

        $this->actingAs($manager)->get(route('leave.balances'))->assertOk()->assertSeeInOrder(['Tom Achebe', '5', '2', '18', '2']);
        $csv = $this->get(route('leave.balances.export', ['year' => 2027]))->assertOk()->streamedContent();
        $rows = collect(explode("\n", trim($csv)))->map(fn (string $line): array => str_getcsv($line, escape: ''));
        $this->assertSame(['Tom Achebe', $tom->email, '25', '0', '3', '22', '0'], $rows->firstWhere(0, 'Tom Achebe'));
    }

    public function test_a_decision_and_a_cancellation_at_the_same_moment_do_not_overwrite_each_other(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $manager = User::factory()->withPermissions('leave.view', 'leave.approve')->create();
        $tom = User::factory()->withPermissions('leave.view')->create();
        $leave = LeaveRequest::factory()->create(['user_id' => $tom->id, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15', 'days' => 2]);

        // Tom cancels while his manager's approval is on its way.
        $this->meanwhileOnceLoaded(LeaveRequest::class, fn (LeaveRequest $loaded) => LeaveRequest::whereKey($loaded->id)->update(['status' => 'cancelled']));
        $this->actingAs($manager)->post(route('leave.decide', $leave), ['decision' => 'approve'])->assertStatus(409);
        $this->assertSame('cancelled', $leave->fresh()->status);
        $this->assertCount(0, $tom->notifications);

        // The manager declines while Tom's cancellation is on its way.
        LeaveRequest::whereKey($leave->id)->update(['status' => 'pending']);
        $this->meanwhileOnceLoaded(LeaveRequest::class, fn (LeaveRequest $loaded) => LeaveRequest::whereKey($loaded->id)->update(['status' => 'declined']));
        $this->actingAs($tom)->post(route('leave.cancel', $leave))->assertStatus(409);
        $this->assertSame('declined', $leave->fresh()->status);
    }
}
