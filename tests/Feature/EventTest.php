<?php

namespace Tests\Feature;

use App\Models\CompanyEvent;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EventTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_sign_up_until_it_is_full_and_move_up_from_the_waiting_list(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-10 09:00:00');
        $organiser = User::factory()->withPermissions('events.view', 'events.create')->create(['name' => 'Derek Lamar']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $alex = User::factory()->create(['name' => 'Alex Moreno']);

        $this->actingAs($tom)->get(route('events.create'))->assertForbidden();
        $this->actingAs($organiser)->post(route('events.store'), ['title' => 'Summer barbecue', 'starts_at' => '2026-12-09 16:00'])
            ->assertSessionHasErrors(['starts_at' => 'Pick a time in the future.']);
        $this->post(route('events.store'), [
            'title' => 'Summer barbecue', 'starts_at' => '2026-12-20 16:00', 'ends_at' => '2026-12-20 19:00', 'location' => 'Yard',
            'capacity' => 2, 'signups_close_at' => '2026-12-18 17:00', 'ask' => 'Any dietary needs?',
        ])->assertSessionHas('status', 'Event added. People can sign up from now.');
        $event = CompanyEvent::sole();

        $this->actingAs($tom)->post(route('events.signup', $event))->assertSessionHasErrors(['answer' => 'Please answer the organiser’s question.'], errorBag: 'signup');
        $this->post(route('events.signup', $event), ['answer' => 'Vegetarian'])->assertSessionHas('status', 'You’re going. See you there.');
        $this->post(route('events.signup', $event), ['answer' => 'Vegetarian'])->assertSessionHasErrors(['answer' => 'You’re already signed up.'], errorBag: 'signup');
        $this->actingAs($priya)->post(route('events.signup', $event), ['answer' => 'None'])->assertSessionHas('status', 'You’re going. See you there.');
        $this->actingAs($sam)->get(route('events.show', $event))->assertOk()->assertSee('Join the waiting list');
        $this->post(route('events.signup', $event), ['answer' => 'No nuts'])
            ->assertSessionHas('status', 'The event is full, so you’re on the waiting list. You’ll be told in the bell if a place comes up.');
        $this->actingAs($alex)->post(route('events.signup', $event), ['answer' => 'Halal']);

        $this->actingAs($sam)->get(route('events.show', $event))->assertOk()
            ->assertSeeInOrder(['Going (2 of 2)', 'Tom Achebe', 'Priya Natarajan', 'Waiting list (2)', 'Sam Okafor', 'Alex Moreno', 'You’re on the waiting list', 'Number 1 in the queue.'])
            ->assertDontSee('Vegetarian');
        $this->actingAs($organiser)->get(route('events.show', $event))->assertOk()->assertSeeInOrder(['Any dietary needs?', 'Tom Achebe', 'Vegetarian']);

        $this->actingAs($tom)->delete(route('events.withdraw', $event))->assertSessionHas('status', 'You’re no longer signed up.');
        $this->assertSame(['going', 'waitlist'], [$this->statusOf($event, $sam), $this->statusOf($event, $alex)]);
        Notification::assertSentTo($sam, DueDateReminder::class, fn (DueDateReminder $reminder): bool => $reminder->title === 'A place came up: Summer barbecue');
        Notification::assertNotSentTo($alex, DueDateReminder::class);

        $this->actingAs($organiser)->put(route('events.update', $event), [
            'title' => 'Summer barbecue', 'starts_at' => '2026-12-20 16:00', 'capacity' => 3, 'signups_close_at' => '2026-12-18 17:00', 'ask' => 'Any dietary needs?',
        ])->assertSessionHas('status', 'Saved. 1 person moved up from the waiting list.');
        $this->assertSame('going', $this->statusOf($event, $alex));

        $this->travelTo('2026-12-18 17:00:00');
        $this->actingAs($tom)->get(route('events.show', $event))->assertOk()->assertSee('Sign-ups are closed.');
        $this->post(route('events.signup', $event), ['answer' => 'Vegetarian'])->assertSessionHasErrors(['answer' => 'Sign-ups for this event have closed.'], errorBag: 'signup');
    }

    public function test_only_the_organiser_or_an_editor_changes_or_cancels_an_event(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-10 09:00:00');
        $organiser = User::factory()->withPermissions('events.view', 'events.create')->create();
        $other = User::factory()->withPermissions('events.view', 'events.create')->create();
        $editor = User::factory()->withPermissions('events.view', 'events.edit')->create();
        $tom = User::factory()->create();
        $event = CompanyEvent::create(['title' => 'Families open day', 'location' => 'Main warehouse', 'starts_at' => '2026-12-20 10:00', 'organiser_id' => $organiser->id]);
        $event->signups()->create(['user_id' => $tom->id, 'status' => 'going']);

        $this->actingAs($other)->get(route('events.edit', $event))->assertForbidden();
        $this->post(route('events.cancel', $event))->assertForbidden();
        $this->actingAs($organiser)->get(route('events.edit', $event))->assertOk();
        $this->actingAs($editor)->get(route('events.show', $event))->assertOk()->assertSee('Cancel the event');

        $this->actingAs($tom)->get(route('events.calendar', $event))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->assertSee('SUMMARY:Families open day', false)->assertSee('LOCATION:Main warehouse', false);

        $this->actingAs($editor)->post(route('events.cancel', $event))->assertSessionHas('status', 'Event cancelled. Everyone signed up has been told.');
        Notification::assertSentTo($tom, DueDateReminder::class, fn (DueDateReminder $reminder): bool => $reminder->title === 'Cancelled: Families open day');
        $this->actingAs($organiser)->get(route('events.edit', $event))->assertForbidden();
        $this->actingAs($tom)->get(route('events.index'))->assertOk()->assertSeeInOrder(['Families open day', 'Cancelled']);
        $this->get(route('events.show', $event))->assertOk()->assertSee('Sign-ups are closed.');
    }

    public function test_an_event_cancelled_while_someone_changes_or_cancels_it_stays_as_it_was(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-10 09:00:00');
        $organiser = User::factory()->withPermissions('events.view', 'events.create')->create();
        $tom = User::factory()->create();
        $event = CompanyEvent::create(['title' => 'Quiz night', 'starts_at' => '2026-12-20 19:00', 'capacity' => 1, 'organiser_id' => $organiser->id]);
        $event->signups()->create(['user_id' => User::factory()->create()->id, 'status' => 'going']);
        $event->signups()->create(['user_id' => $tom->id, 'status' => 'waitlist']);
        // Someone else cancels it just after the next request loads it.
        $cancelNext = true;
        CompanyEvent::retrieved(function (CompanyEvent $loaded) use (&$cancelNext): void {
            if ($cancelNext) {
                $cancelNext = false;
                CompanyEvent::whereKey($loaded->id)->toBase()->update(['cancelled_at' => now()]);
            }
        });

        $this->actingAs($organiser)->put(route('events.update', $event), ['title' => 'Quiz night', 'starts_at' => '2026-12-20T19:00', 'capacity' => 2])->assertStatus(409);
        $this->assertSame(['waitlist', 1], [$this->statusOf($event, $tom), $event->fresh()->capacity]);

        CompanyEvent::whereKey($event->id)->toBase()->update(['cancelled_at' => null]);
        $cancelNext = true;
        $this->post(route('events.cancel', $event))->assertStatus(409);
        Notification::assertNothingSentTo($tom);
    }

    private function statusOf(CompanyEvent $event, User $person): ?string
    {
        return $event->signups()->where('user_id', $person->id)->value('status');
    }
}
