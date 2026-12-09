<?php

namespace Tests\Feature;

use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_minutes_record_attendees_and_actions_that_owners_tick_off(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-09 15:00:00');
        $alex = User::factory()->create(['name' => 'Alex Morgan']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($alex)->post(route('meetings.store'), ['title' => 'Safety meeting', 'held_on' => '2026-12-10'])->assertSessionHasErrors('held_on');
        $this->post(route('meetings.store'), ['title' => 'Safety meeting', 'held_on' => '2026-12-09', 'notes' => 'Racking discussed.', 'attendees' => [$alex->id, $priya->id]])
            ->assertRedirect();
        $meeting = Meeting::sole();
        $this->assertSame(['Alex Morgan', 'Priya Natarajan'], $meeting->attendees->pluck('name')->all());

        $this->post(route('meetings.actions.store', $meeting), ['description' => 'Re-anchor aisle 4 racking', 'owner_id' => $priya->id, 'due_on' => '2026-12-16'])->assertSessionHas('status', 'Action added.');
        $this->post(route('meetings.actions.store', $meeting), ['description' => 'Book the inspection', 'owner_id' => $alex->id]);
        Notification::assertSentTo($priya, DueDateReminder::class, fn (DueDateReminder $reminder): bool => $reminder->title === 'New action for you by 16 Dec');
        Notification::assertNotSentTo($alex, DueDateReminder::class);
        $action = MeetingAction::where('owner_id', $priya->id)->sole();

        // Others can read it but not change it; the owner can tick their own action.
        $this->actingAs($tom)->get(route('meetings.show', $meeting))->assertOk()->assertSee('Re-anchor aisle 4 racking')->assertDontSee('Add an action');
        $this->post(route('meetings.actions.toggle', [$meeting, $action]))->assertForbidden();
        $this->put(route('meetings.update', $meeting), ['title' => 'Mine now', 'held_on' => '2026-12-09'])->assertForbidden();

        $this->actingAs($priya)->get(route('meetings.index'))->assertOk()->assertSeeInOrder(['Your actions', 'Re-anchor aisle 4 racking']);
        $this->post(route('meetings.actions.toggle', [$meeting, $action]))->assertSessionHas('status', 'Action done.');
        $this->assertSame($priya->id, $action->fresh()->done_by_id);
        $this->post(route('meetings.actions.store', $meeting), ['description' => 'Sneaky'])->assertForbidden();

        $this->actingAs($alex)->put(route('meetings.update', $meeting), ['title' => 'Weekly safety meeting', 'held_on' => '2026-12-09', 'attendees' => [$tom->id]])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Tom Achebe'], $meeting->fresh()->attendees->pluck('name')->all());
        $this->get(route('meetings.index', ['q' => 'weekly']))->assertSee('1 of 2 open');

        $this->delete(route('meetings.destroy', $meeting))->assertRedirect(route('meetings.index'));
        $this->assertSame(0, MeetingAction::count());
    }
}
