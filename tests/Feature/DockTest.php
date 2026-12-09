<?php

namespace Tests\Feature;

use App\Models\DockBooking;
use App\Models\LoadingDock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DockTest extends TestCase
{
    use RefreshDatabase;

    public function test_slots_are_booked_without_clashes_and_goods_in_tracks_the_vehicles(): void
    {
        $this->travelTo('2026-12-09 07:00:00');
        $buyer = User::factory()->withPermissions('docks.view', 'docks.create')->create();
        $goodsIn = User::factory()->withPermissions('docks.view', 'docks.create', 'docks.edit')->create();

        $this->actingAs($goodsIn)->post(route('docks.store'), ['name' => 'Dock 1'])->assertSessionHas('status', 'Added Dock 1.');
        $this->post(route('docks.store'), ['name' => 'Dock 1'])->assertSessionHasErrors(['name' => 'There is already a dock with that name.'], errorBag: 'dock');
        $dock = LoadingDock::sole();

        $slot = fn (array $overrides = []): array => $overrides + ['loading_dock_id' => $dock->id, 'kind' => 'delivery', 'haulier' => 'Nordic Fixings', 'date' => '2026-12-09', 'from' => '09:00', 'to' => '10:00'];
        $this->actingAs($buyer)->post(route('docks.book'), $slot(['reference' => 'PO-0042']))->assertSessionHas('status', 'Booked Dock 1 09:00–10:00 on Wed 9 Dec for Nordic Fixings.');
        $this->post(route('docks.book'), $slot(['haulier' => 'Swift', 'from' => '09:30', 'to' => '10:30']))
            ->assertSessionHasErrors(['from' => 'Dock 1 is booked 09:00–10:00 for Nordic Fixings.'], errorBag: 'booking');
        $this->post(route('docks.book'), $slot(['from' => '06:00', 'to' => '06:30']))->assertSessionHasErrors(['from' => 'That time has already gone.'], errorBag: 'booking');
        $this->post(route('docks.book'), $slot(['from' => '11:10', 'to' => '12:00']))->assertSessionHasErrors('from', errorBag: 'booking');
        $this->post(route('docks.book'), $slot(['from' => '11:00', 'to' => '16:00']))->assertSessionHasErrors(['to' => 'Book at most 4 hours at a time.'], errorBag: 'booking');
        $this->post(route('docks.book'), $slot(['haulier' => 'Swift', 'kind' => 'collection', 'from' => '10:00', 'to' => '11:00']))->assertSessionHasNoErrors('booking');

        $this->get(route('docks.index'))->assertOk()->assertSeeInOrder(['09:00–10:00', 'Nordic Fixings', '10:00–11:00', 'Swift']);
        $nordic = DockBooking::where('haulier', 'Nordic Fixings')->sole();
        $this->post(route('docks.arrive', $nordic))->assertForbidden();

        $this->actingAs($goodsIn)->post(route('docks.depart', $nordic))->assertSessionHas('status', 'Mark it arrived first.');
        $this->post(route('docks.arrive', $nordic))->assertSessionHas('status', 'Nordic Fixings is on Dock 1.');
        $this->post(route('docks.depart', $nordic))->assertSessionHas('status', 'Nordic Fixings has left Dock 1.');
        $this->assertSame('departed', $nordic->fresh()->state());
        $this->delete(route('docks.cancel', $nordic))->assertSessionHas('status', 'The vehicle has already arrived.');

        $swift = DockBooking::where('haulier', 'Swift')->sole();
        $other = User::factory()->withPermissions('docks.view', 'docks.create')->create();
        $this->actingAs($other)->delete(route('docks.cancel', $swift))->assertForbidden();
        $this->actingAs($buyer)->delete(route('docks.cancel', $swift))->assertSessionHas('status', 'Cancelled Swift on Dock 1.');

        $this->actingAs($goodsIn)->post(route('docks.toggle', $dock))->assertSessionHas('status', 'Dock 1 is out of use.');
        $this->actingAs($buyer)->post(route('docks.book'), $slot(['from' => '14:00', 'to' => '15:00']))->assertSessionHasErrors(['loading_dock_id' => 'Dock 1 is out of use.'], errorBag: 'booking');
    }
}
