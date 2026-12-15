<?php

namespace Tests\Feature;

use App\Models\AfterHoursRequest;
use App\Models\Building;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AfterHoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_requests_are_made_approved_and_listed_for_tonight(): void
    {
        $this->travelTo('2026-12-09 14:00:00'); // A Wednesday.
        $building = Building::factory()->create(['name' => 'Building C']);
        $engineer = User::factory()->create(['name' => 'Tom Achebe']);
        $guard = User::factory()->withPermissions('after_hours.view', 'after_hours.create', 'after_hours.approve')->create(['name' => 'Sam Okafor']);
        $ask = fn (array $overrides = []): array => $overrides + ['starts_at' => '2026-12-09T18:00', 'ends_at' => '2026-12-09T22:00', 'building_id' => $building->id, 'area' => 'Server room', 'reason' => 'Switch upgrade'];

        $this->actingAs($engineer);
        $this->post(route('after-hours.store'), $ask(['starts_at' => '2026-12-09T09:00', 'ends_at' => '2026-12-09T17:00']))
            ->assertSessionHasErrors(['starts_at' => 'The start can’t be in the past.'], errorBag: 'request');
        $this->post(route('after-hours.store'), $ask(['starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T17:00']))
            ->assertSessionHasErrors(['starts_at' => 'That’s all within normal hours (weekdays 7:00–19:00), so no request is needed.'], errorBag: 'request');
        $this->post(route('after-hours.store'), $ask(['ends_at' => '2026-12-10T12:00']))
            ->assertSessionHasErrors(['ends_at' => 'One request can cover up to 16 hours.'], errorBag: 'request');

        $this->post(route('after-hours.store'), $ask())->assertSessionHas('status', 'Request sent to security.');
        $this->assertSame('Out of hours tonight: Tom Achebe', $guard->notifications()->sole()->data['title']);
        $this->post(route('after-hours.store'), $ask(['starts_at' => '2026-12-09T21:00', 'ends_at' => '2026-12-09T23:00']))
            ->assertSessionHasErrors(['starts_at' => 'You already have a request covering some of that time.'], errorBag: 'request');
        // Saturday daytime counts as out of hours.
        $this->post(route('after-hours.store'), $ask(['starts_at' => '2026-12-12T10:00', 'ends_at' => '2026-12-12T13:00', 'reason' => 'Stocktake']))->assertSessionHasNoErrors();
        $this->assertCount(1, $guard->notifications()->get(), 'Saturday’s request waits for the morning reminder.');

        $tonight = AfterHoursRequest::where('reason', 'Switch upgrade')->sole();
        $this->get(route('after-hours.index', ['tab' => 'tonight']))->assertOk()->assertDontSee('Coming up')->assertSeeInOrder(['Switch upgrade', 'Waiting']);
        $this->post(route('after-hours.approve', $tonight))->assertForbidden();

        $this->actingAs($guard)->get(route('after-hours.index', ['tab' => 'pending']))->assertOk()->assertSeeInOrder(['Tom Achebe', 'Wed 9 Dec, 18:00–22:00', 'Building C · Server room', 'Switch upgrade', 'Approve']);
        $this->post(route('after-hours.decline', $tonight))->assertSessionHasErrors(['decision_note' => 'Say why it is declined.'], errorBag: 'decide'.$tonight->id);
        $this->post(route('after-hours.approve', $tonight))->assertSessionHas('status', 'Approved: Tom Achebe, Wed 9 Dec, 18:00–22:00.');
        $this->post(route('after-hours.decline', $tonight), ['decision_note' => 'No'])->assertSessionHas('status', 'That request was already dealt with, or has passed.');
        $this->assertSame('Out of hours approved: Wed 9 Dec, 18:00–22:00', $engineer->notifications()->sole()->data['title']);

        $saturday = AfterHoursRequest::where('reason', 'Stocktake')->sole();
        $this->post(route('after-hours.decline', $saturday), ['decision_note' => 'Do it Friday'])->assertSessionHas('status', 'Declined: Tom Achebe, Sat 12 Dec, 10:00–13:00.');

        $this->get(route('after-hours.index'))->assertSeeInOrder(['Tonight', 'Tom Achebe', 'Wed 9 Dec, 18:00–22:00'])->assertDontSee('Stocktake');

        // The engineer can cancel; then it drops off tonight's list.
        $this->actingAs($engineer)->post(route('after-hours.cancel', $tonight))->assertSessionHas('status', 'Request cancelled.');
        $this->actingAs($guard)->get(route('after-hours.index'))->assertSee('Nobody is booked in tonight.');
    }

    public function test_you_cannot_approve_your_own_request(): void
    {
        $this->travelTo('2026-12-09 14:00:00');
        $guard = User::factory()->withPermissions('after_hours.view', 'after_hours.create', 'after_hours.approve')->create();
        $own = AfterHoursRequest::create(['user_id' => $guard->id, 'building_id' => Building::factory()->create()->id, 'starts_at' => '2026-12-09 20:00', 'ends_at' => '2026-12-09 23:00', 'reason' => 'Patrol']);

        $this->actingAs($guard)->post(route('after-hours.approve', $own))->assertForbidden();
        $this->actingAs(User::factory()->create())->post(route('after-hours.cancel', $own))->assertForbidden();
        $this->assertSame('pending', $own->refresh()->status);
    }

    public function test_a_request_declined_meanwhile_is_not_cancelled_over_it(): void
    {
        $this->travelTo('2026-12-09 14:00:00');
        $engineer = User::factory()->create();
        $request = AfterHoursRequest::create(['user_id' => $engineer->id, 'building_id' => Building::factory()->create()->id, 'starts_at' => '2026-12-09 20:00', 'ends_at' => '2026-12-09 23:00', 'reason' => 'Server move']);

        $this->meanwhileOnceLoaded(AfterHoursRequest::class, fn (AfterHoursRequest $loaded) => AfterHoursRequest::whereKey($loaded->id)->update(['status' => 'declined']));
        $this->actingAs($engineer)->post(route('after-hours.cancel', $request))->assertStatus(409);
        $this->assertSame('declined', $request->refresh()->status);
    }

    public function test_tonight_runs_to_the_next_working_morning(): void
    {
        $this->travelTo('2026-12-11 20:00:00'); // Friday night.
        $this->assertSame('2026-12-14 07:00', AfterHoursRequest::tonight()[1]->format('Y-m-d H:i'));
        $this->travelTo('2026-12-09 03:00:00');
        $this->assertSame('2026-12-09 07:00', AfterHoursRequest::tonight()[1]->format('Y-m-d H:i'));
    }
}
