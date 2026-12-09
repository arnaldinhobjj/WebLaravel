<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\ReturnToWorkInterview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnToWorkTest extends TestCase
{
    use RefreshDatabase;

    public function test_managers_record_interviews_after_sick_leave_ends(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $manager = User::factory()->withPermissions('leave.view', 'leave.approve')->create(['name' => 'Helena Brandt']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $sick = fn (User $who, string $from, string $to, string $status = 'approved', string $type = 'sick'): LeaveRequest => LeaveRequest::create(['user_id' => $who->id, 'type' => $type, 'starts_on' => $from, 'ends_on' => $to, 'days' => 2, 'status' => $status]);

        $toms = $sick($tom, '2026-12-03', '2026-12-04');
        $sick($sam, '2026-12-08', '2026-12-10');
        $sick($sam, '2026-12-01', '2026-12-02', 'pending');
        $sick($sam, '2026-11-20', '2026-11-21', 'approved', 'annual');
        $sick($sam, '2026-08-01', '2026-08-02');
        $own = $sick($manager, '2026-12-01', '2026-12-02');

        // Only Tom's ended, approved sick leave from the last 60 days, not the manager's own.
        $this->actingAs($manager)->get(route('return-to-work.index'))->assertOk()
            ->assertSee('Tom Achebe')->assertDontSee('Sam Okafor')->assertDontSee('id="leave-'.$own->id.'"', false);

        $this->post(route('return-to-work.store', $toms), ['held_on' => '2026-12-03', 'fit_for_work' => '1'])
            ->assertSessionHasErrors(['held_on' => 'Hold it once they’re back, after 4 Dec.'], errorBag: 'rtw'.$toms->id);
        $this->post(route('return-to-work.store', $toms), ['held_on' => '2026-12-04', 'fit_for_work' => '1'])
            ->assertSessionHasErrors(['held_on' => 'Hold it once they’re back, after 4 Dec.'], errorBag: 'rtw'.$toms->id);
        $this->post(route('return-to-work.store', $toms), ['held_on' => '2026-12-07', 'fit_for_work' => '0'])
            ->assertSessionHasErrors(['adjustments' => 'Say what will change, or when they’ll be fit.'], errorBag: 'rtw'.$toms->id);
        $this->post(route('return-to-work.store', $toms), ['held_on' => '2026-12-07', 'fit_for_work' => '0', 'adjustments' => 'No lifting for two weeks', 'notes' => 'Back strain.'])
            ->assertRedirect(route('return-to-work.index'))->assertSessionHas('status', 'Interview with Tom Achebe recorded.');
        $this->post(route('return-to-work.store', $toms), ['held_on' => '2026-12-08', 'fit_for_work' => '1'])
            ->assertSessionHas('status', 'Tom Achebe’s interview was already recorded.');

        $interview = ReturnToWorkInterview::sole();
        $this->assertFalse($interview->fit_for_work);
        $this->assertSame($manager->id, $interview->interviewer_id);
        $this->get(route('return-to-work.index'))->assertSee('No interviews due.');
        $this->get(route('return-to-work.index', ['tab' => 'done']))->assertSeeInOrder(['7 Dec 2026', 'Tom Achebe', 'Adjustments', 'No lifting for two weeks', 'Helena Brandt']);

        $this->post(route('return-to-work.store', $own), ['held_on' => '2026-12-07', 'fit_for_work' => '1'])->assertForbidden();
        $this->actingAs($tom)->get(route('return-to-work.index'))->assertForbidden();
    }
}
