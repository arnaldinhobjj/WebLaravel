<?php

namespace Tests\Feature;

use App\Models\ExitInterview;
use App\Models\LeaverChecklist;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExitInterviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_record_an_exit_interview_and_see_why_people_leave(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $derek = User::factory()->create(['name' => 'Derek Lamar']);
        $checklist = LeaverChecklist::create(['user_id' => $derek->id, 'leaves_on' => '2026-12-19']);
        $this->actingAs(User::factory()->withPermissions('onboarding.view', 'onboarding.edit')->create());

        $this->put(route('leavers.exit-interview.save', $checklist), ['held_on' => '2026-12-09', 'would_return' => 'maybe'])
            ->assertSessionHasErrors(['reasons' => 'Tick at least one reason they gave for leaving.'], errorBag: 'exit');
        $this->from(route('leavers.show', $checklist))->followingRedirects()->put(route('leavers.exit-interview.save', $checklist), ['held_on' => '2026-12-09', 'would_return' => 'maybe', 'reasons' => ['pay', 'nonsense']])
            ->assertSee('value="pay" checked', false);
        $this->put(route('leavers.exit-interview.save', $checklist), ['held_on' => '2026-12-09', 'reasons' => ['progression', 'commute'], 'would_return' => 'maybe', 'comments' => 'Offered a role nearer home.'])
            ->assertSessionHas('status', 'Exit interview saved.');
        $this->put(route('leavers.exit-interview.save', $checklist), ['held_on' => '2026-12-09', 'reasons' => ['progression'], 'would_return' => 'yes'])
            ->assertSessionHas('status', 'Exit interview saved.');

        $interview = ExitInterview::sole();
        $this->assertSame([['progression'], 'yes', null], [$interview->reasons, $interview->would_return, $interview->comments]);
        $this->get(route('leavers.show', $checklist))->assertOk()->assertSee('value="progression" checked', false)->assertDontSee('value="commute" checked', false);
        $this->get(route('leavers.index'))->assertOk()->assertSeeInOrder(['Why people leave', '1 exit interview', 'No room to progress', 'Would come back: Yes 1, Maybe 0, No 0']);
    }

    public function test_exit_interviews_are_hidden_from_people_who_only_see_leavers(): void
    {
        $checklist = LeaverChecklist::create(['user_id' => User::factory()->create()->id, 'leaves_on' => today()]);
        $checklist->exitInterview()->create(['held_on' => today(), 'reasons' => ['manager'], 'would_return' => 'no', 'comments' => 'My manager never listened.']);

        $this->actingAs(User::factory()->withPermissions('onboarding.view')->create());
        $this->get(route('leavers.show', $checklist))->assertOk()->assertDontSee('My manager never listened.')->assertDontSee('Exit interview');
        $this->get(route('leavers.index'))->assertOk()->assertDontSee('Why people leave');
        $this->put(route('leavers.exit-interview.save', $checklist), ['held_on' => today()->toDateString(), 'reasons' => ['pay'], 'would_return' => 'yes'])->assertForbidden();
        $this->assertSame(['manager'], ExitInterview::sole()->reasons);
    }
}
