<?php

namespace Tests\Feature;

use App\Models\CourierBooking;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_parcel_is_asked_for_booked_and_followed_until_delivered(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => ['couriers.view', 'couriers.create']]);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $mailroom = User::factory()->withPermissions('couriers.view', 'couriers.create', 'couriers.edit')->create(['name' => 'Tom Achebe']);
        $request = ['recipient' => 'Harbour Lane Solicitors', 'address' => "4 Harbour Lane\nBristol", 'postcode' => 'bs1 4qa', 'contents' => 'Signed lease', 'parcels' => 1, 'service' => 'timed', 'needed_by' => '2026-12-12'];

        $this->actingAs($priya)->post(route('couriers.store'), [...$request, 'needed_by' => '2026-12-09'])->assertSessionHasErrors(['needed_by' => 'That day has gone.']);
        $response = $this->post(route('couriers.store'), $request);
        $booking = CourierBooking::sole();
        $response->assertSessionHas('status', "Asked for a courier ({$booking->number()}). The mailroom will book it.");
        $this->assertSame(['BS1 4QA', 'requested', $priya->id], [$booking->postcode, $booking->status, $booking->requested_by_id]);
        $this->assertSame(['Courier to book: Harbour Lane Solicitors — Priya Natarajan asked for 1 parcel to go next day, before noon, needed by Sat 12 Dec.'], $mailroom->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->post(route('couriers.book', $booking), ['carrier' => 'dpd'])->assertForbidden();

        $this->actingAs($mailroom)->get(route('couriers.index'))->assertOk()->assertSeeInOrder(['Waiting to be booked', '1', $booking->number(), 'Harbour Lane Solicitors', 'Priya Natarajan', 'Waiting to be booked']);
        $booking->forceFill(['created_at' => '2026-12-10 09:00:00'])->save();
        $this->post(route('couriers.book', $booking), ['carrier' => 'dpd', 'service' => 'timed', 'collection_on' => '2026-12-09'])
            ->assertSessionHasErrorsIn('book', ['collection_on' => 'It can’t be collected before it was asked for.']);
        $this->post(route('couriers.book', $booking), ['carrier' => 'dpd', 'service' => 'timed', 'collection_on' => '2026-12-11', 'tracking_number' => '1550 123', 'cost' => '£9'])
            ->assertSessionHasErrorsIn('book', ['cost' => 'Give the cost in pounds, e.g. 12 or 12.50.']);
        $this->post(route('couriers.book', $booking), ['carrier' => 'dpd', 'service' => 'timed', 'collection_on' => '2026-12-11', 'tracking_number' => '1550 123', 'cost' => '12.95'])
            ->assertSessionHas('status', 'Booked with DPD.');
        $this->assertSame(['booked', 1295, $mailroom->id], [$booking->refresh()->status, $booking->cost_cents, $booking->booked_by_id]);
        $this->assertSame('Courier booked: Harbour Lane Solicitors — DPD, collecting Fri 11 Dec, tracking 1550 123.', $priya->notifications()->latest()->first()->data['title'].' — '.$priya->notifications()->latest()->first()->data['detail']);
        $this->actingAs($priya)->get(route('couriers.show', $booking))->assertOk()
            ->assertSee('https://track.dpd.co.uk/parcels/1550%20123', false)->assertDontSee('£12.95')->assertDontSee('Cancel this request');
        $this->post(route('couriers.cancel', $booking))->assertStatus(409);

        $this->travelTo('2026-12-18 10:00:00');
        $this->actingAs($mailroom)->post(route('couriers.progress', $booking), ['to' => 'collected']);
        $this->assertSame(['collected', '2026-12-11'], [$booking->refresh()->status, $booking->collection_on->toDateString()]);
        $this->get(route('couriers.index'))->assertSeeInOrder(['Missed collection or slow', '1', 'Spent this month', '£12.95', 'On its way', 'over 5 days']);
        $this->post(route('couriers.progress', $booking), ['to' => 'delivered', 'delivered_on' => '2026-12-10'])
            ->assertSessionHasErrorsIn('progress', ['delivered_on' => 'It can’t arrive before it was collected.']);
        $this->post(route('couriers.progress', $booking), ['to' => 'delivered', 'delivered_on' => '2026-12-12'])->assertSessionHas('status', 'Marked as delivered.');
        $this->assertSame('Delivered: Harbour Lane Solicitors', $priya->notifications()->latest()->first()->data['title']);
        $this->post(route('couriers.progress', $booking), ['to' => 'failed', 'status_note' => 'Lost'])->assertStatus(409);
        $this->assertSame('delivered', $booking->refresh()->status);
    }

    public function test_a_booking_changed_meanwhile_is_not_marked_collected_on_the_old_day(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $mailroom = User::factory()->withPermissions('couriers.view', 'couriers.edit')->create();
        $booking = CourierBooking::create(['requested_by_id' => $mailroom->id, 'recipient' => 'Harbour Lane Solicitors', 'address' => 'Bristol', 'postcode' => 'BS1 4QA', 'contents' => 'Lease', 'parcels' => 1,
            'service' => 'timed', 'status' => 'booked', 'carrier' => 'dpd', 'collection_on' => '2026-12-10']);
        // A colleague rebooks it for Monday with another carrier just after this request loads it.
        $rebooked = false;
        CourierBooking::retrieved(function (CourierBooking $loaded) use (&$rebooked): void {
            if (! $rebooked) {
                $rebooked = true;
                CourierBooking::whereKey($loaded->id)->toBase()->update(['carrier' => 'royal_mail', 'collection_on' => '2026-12-14']);
            }
        });

        $this->actingAs($mailroom)->post(route('couriers.progress', $booking), ['to' => 'collected'])->assertStatus(409);
        $this->assertTrue($rebooked);
        $this->assertSame(['booked', '2026-12-14'], [$booking->fresh()->status, $booking->fresh()->collection_on->toDateString()]);
    }

    public function test_people_see_and_cancel_only_their_own(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $priya = User::factory()->withPermissions('couriers.view', 'couriers.create')->create();
        $sam = User::factory()->withPermissions('couriers.view', 'couriers.create')->create();
        $fields = ['address' => '1 High Street', 'postcode' => 'BA1 1AA', 'contents' => 'Papers', 'parcels' => 1, 'service' => 'standard', 'status' => 'requested'];
        $mine = CourierBooking::create([...$fields, 'recipient' => 'Mine Ltd', 'requested_by_id' => $priya->id]);
        $theirs = CourierBooking::create([...$fields, 'recipient' => 'Theirs Ltd', 'requested_by_id' => $sam->id]);

        $this->actingAs(User::factory()->create())->get(route('couriers.index'))->assertForbidden();
        $this->actingAs($priya)->get(route('couriers.index'))->assertOk()->assertSee('Mine Ltd')->assertDontSee('Theirs Ltd')->assertDontSee('Missed collection or slow');
        $this->get(route('couriers.show', $theirs))->assertNotFound();
        $this->post(route('couriers.cancel', $theirs))->assertNotFound();
        $this->get(route('couriers.show', $mine))->assertSee('Cancel this request');
        $this->post(route('couriers.cancel', $mine))->assertSessionHas('status', 'Cancelled.');
        $this->assertSame(['cancelled', 'requested'], [$mine->refresh()->status, $theirs->refresh()->status]);
        $this->post(route('couriers.progress', $theirs), ['to' => 'collected'])->assertForbidden();
    }
}
