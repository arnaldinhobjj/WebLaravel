<?php

namespace Tests\Feature;

use App\Models\EvCharger;
use App\Models\EvChargerBooking;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EvChargingTest extends TestCase
{
    use RefreshDatabase;

    public function test_chargers_are_booked_in_fair_slots(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $manager = User::factory()->withPermissions('ev_charging.view', 'ev_charging.create', 'ev_charging.edit')->create(['name' => 'Alex Morgan']);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        $this->actingAs($manager)->post(route('ev-charging.chargers.store'), ['name' => 'Bay 1', 'location' => 'Visitor car park', 'power_kw' => 7.4])->assertSessionHas('status', 'Added Bay 1.');
        $this->post(route('ev-charging.chargers.store'), ['name' => 'Bay 1'])->assertSessionHasErrors(['name' => 'There is already a charger with that name.'], errorBag: 'charger');
        $this->post(route('ev-charging.chargers.store'), ['name' => 'Bay 2']);
        [$bay1, $bay2] = EvCharger::orderBy('name')->get()->all();

        $this->actingAs($priya)->post(route('ev-charging.store'), ['ev_charger_id' => $bay1->id, 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T12:00', 'registration' => 'ab12 cde'])
            ->assertSessionHas('status', 'Booked Bay 1, Thu 10 Dec 09:00–12:00. Please move your car when your slot ends.');
        $this->post(route('ev-charging.store'), ['ev_charger_id' => $bay2->id, 'starts_at' => '2026-12-10T14:00', 'ends_at' => '2026-12-10T15:00'])
            ->assertSessionHasErrors(['starts_at' => 'You already have a slot on Thu 10 Dec. One a day, so everyone gets a turn.']);
        $this->actingAs($sam)->post(route('ev-charging.store'), ['ev_charger_id' => $bay1->id, 'starts_at' => '2026-12-10T11:00', 'ends_at' => '2026-12-10T13:00'])
            ->assertSessionHasErrors(['starts_at' => 'Bay 1 is booked by Priya Natarajan, Thu 10 Dec 09:00–12:00.']);
        $this->post(route('ev-charging.store'), ['ev_charger_id' => $bay2->id, 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T14:00'])
            ->assertSessionHasErrors(['ends_at' => 'Book a charger for at most 4 hours, so everyone gets a turn.']);
        $this->post(route('ev-charging.store'), ['ev_charger_id' => $bay2->id, 'starts_at' => '2026-12-18T09:00', 'ends_at' => '2026-12-18T10:00'])
            ->assertSessionHasErrors(['starts_at' => 'Chargers can be booked up to 7 days ahead.']);
        $this->post(route('ev-charging.store'), ['ev_charger_id' => $bay1->id, 'starts_at' => '2026-12-10T12:00', 'ends_at' => '2026-12-10T16:00'])->assertSessionHas('status');

        $this->get(route('ev-charging.index'))->assertOk()->assertSeeInOrder(['Bay 1', 'Visitor car park', '7.4 kW', '09:00–12:00', 'Priya Natarajan', 'AB12 CDE', '12:00–16:00', 'Sam Okafor', 'Bay 2', 'Free all day.']);

        $this->actingAs($manager)->post(route('ev-charging.chargers.toggle', $bay2))->assertSessionHas('status', 'Bay 2 is out of use.');
        $this->actingAs($sam)->post(route('ev-charging.store'), ['ev_charger_id' => $bay2->id, 'starts_at' => '2026-12-11T09:00', 'ends_at' => '2026-12-11T10:00'])
            ->assertSessionHasErrors(['ev_charger_id' => 'Bay 2 is out of use.']);

        $priyas = EvChargerBooking::where('user_id', $priya->id)->sole();
        $this->delete(route('ev-charging.destroy', $priyas))->assertForbidden();
        $this->actingAs($priya)->delete(route('ev-charging.destroy', $priyas))->assertSessionHas('status', 'Cancelled Bay 1, Thu 10 Dec 09:00–12:00.');
        $this->assertSame(1, EvChargerBooking::count());
    }

    public function test_the_person_booking_is_locked_before_their_slots_that_day_are_counted(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $priya = User::factory()->create();
        $bay = EvCharger::create(['name' => 'Bay 1']);
        $queries = [];
        $outside = DB::connection($bay->getConnectionName())->transactionLevel();
        DB::connection($bay->getConnectionName())->listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = [DB::connection($query->connectionName)->transactionLevel(), strtolower($query->sql), $query->bindings];
        });

        $this->actingAs($priya)->post(route('ev-charging.store'), ['ev_charger_id' => $bay->id, 'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T10:00'])->assertSessionHas('status');

        // Two bookings sent at once for different chargers wait for each other here, so only one is her one a day.
        $lock = collect($queries)->search(fn (array $q): bool => $q[0] > $outside && preg_match('/\bfrom\W+users\b/', $q[1]) === 1 && $q[2] === [$priya->id]);
        $count = collect($queries)->search(fn (array $q): bool => str_contains($q[1], 'count(*)') && str_contains($q[1], 'ev_charger_bookings'));
        $this->assertIsInt($lock);
        $this->assertLessThan($count, $lock);
    }

    public function test_only_managers_add_chargers(): void
    {
        Tag::everyone()->update(['permissions' => ['ev_charging.view', 'ev_charging.create']]);
        $charger = EvCharger::create(['name' => 'Bay 1']);
        $this->actingAs(User::factory()->create())->get(route('ev-charging.index'))->assertOk()->assertDontSee('Add a charger');
        $this->post(route('ev-charging.chargers.store'), ['name' => 'Bay 9'])->assertForbidden();
        $this->post(route('ev-charging.chargers.toggle', $charger))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('ev-charging.index'))->assertForbidden();
    }
}
