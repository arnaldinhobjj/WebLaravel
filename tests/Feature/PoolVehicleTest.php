<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBooking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoolVehicleTest extends TestCase
{
    use RefreshDatabase;

    public function test_pool_vehicles_are_booked_without_clashes(): void
    {
        $this->travelTo('2026-12-09 08:00:00');
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $leaf = Vehicle::factory()->create(['registration' => 'HN19DEX', 'make_model' => 'Nissan Leaf', 'status' => 'active', 'user_id' => null]);
        $driven = Vehicle::factory()->create(['registration' => 'LK70PRN', 'status' => 'active', 'user_id' => $tom->id]);

        $this->actingAs($priya)->get(route('pool-vehicles.index'))->assertOk()->assertSee('HN19DEX')->assertDontSee('LK70PRN');
        $this->post(route('pool-vehicles.store'), ['vehicle_id' => $leaf->id, 'starts_at' => '2026-12-09T09:00', 'ends_at' => '2026-12-09T13:00', 'purpose' => 'Supplier visit'])
            ->assertSessionHas('status', 'Booked HN19DEX, Wed 9 Dec 09:00 – 13:00. Do a walkaround check before you drive.');
        $this->post(route('pool-vehicles.store'), ['vehicle_id' => $driven->id, 'starts_at' => '2026-12-09T09:00', 'ends_at' => '2026-12-09T10:00', 'purpose' => 'x'])
            ->assertSessionHasErrors(['vehicle_id' => 'LK70PRN isn’t a pool vehicle.']);
        $this->post(route('pool-vehicles.store'), ['vehicle_id' => $leaf->id, 'starts_at' => '2026-12-12T09:00', 'ends_at' => '2026-12-16T09:00', 'purpose' => 'Long trip'])
            ->assertSessionHasErrors(['ends_at' => 'Book a pool vehicle for at most 72 hours.']);

        $this->actingAs($tom)->post(route('pool-vehicles.store'), ['vehicle_id' => $leaf->id, 'starts_at' => '2026-12-09T12:00', 'ends_at' => '2026-12-09T15:00', 'purpose' => 'Bank'])
            ->assertSessionHasErrors(['starts_at' => 'HN19DEX is booked by Priya Natarajan, Wed 9 Dec 09:00 – 13:00.']);
        $this->post(route('pool-vehicles.store'), ['vehicle_id' => $leaf->id, 'starts_at' => '2026-12-09T13:00', 'ends_at' => '2026-12-10T10:00', 'purpose' => 'Overnight at Bracken'])->assertSessionHasNoErrors();
        $this->get(route('pool-vehicles.index'))->assertSeeInOrder(['09:00–13:00', 'Priya Natarajan', 'Wed 9 Dec 13:00 – Thu 10 Dec 10:00', 'Tom Achebe']);

        $priyas = VehicleBooking::where('user_id', $priya->id)->sole();
        $this->delete(route('pool-vehicles.destroy', $priyas))->assertForbidden();
        $this->actingAs($priya)->delete(route('pool-vehicles.destroy', $priyas))->assertSessionHas('status', 'Cancelled HN19DEX, Wed 9 Dec 09:00 – 13:00.');

        $nobody = User::factory()->create();
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($nobody)->get(route('pool-vehicles.index'))->assertForbidden();
    }
}
