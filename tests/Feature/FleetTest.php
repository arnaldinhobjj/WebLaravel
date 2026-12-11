<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FleetTest extends TestCase
{
    use RefreshDatabase;

    public function test_vehicles_flag_due_dates_and_keep_mileage_in_order(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('fleet.view', 'fleet.create', 'fleet.edit', 'fleet.delete')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($manager)->post(route('fleet.store'), [
            'registration' => 'lk70 prn', 'make_model' => 'Ford Transit', 'kind' => 'van', 'status' => 'active', 'user_id' => $tom->id,
            'mot_due_on' => '2026-12-20', 'service_due_on' => '2026-11-30',
        ])->assertSessionHas('status', 'Added LK70PRN.');
        $van = Vehicle::sole();
        $this->post(route('fleet.store'), ['registration' => 'LK70PRN', 'make_model' => 'Twin', 'kind' => 'van', 'status' => 'active'])
            ->assertSessionHasErrors(['registration' => 'That vehicle is already on the fleet.']);
        Vehicle::factory()->create(['registration' => 'FAR1', 'mot_due_on' => '2027-06-01', 'service_due_on' => '2027-05-01']);

        $this->get(route('fleet.index', ['tab' => 'due']))->assertOk()->assertSee('LK70PRN')->assertDontSee('FAR1')->assertSee('Overdue 30 Nov 2026')->assertSee('Due 20 Dec 2026');
        $this->get(route('fleet.index', ['q' => 'achebe']))->assertOk()->assertSee('LK70PRN')->assertDontSee('FAR1');

        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-01-05', 'odometer' => 41000])->assertSessionHasNoErrors();
        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-12-01', 'odometer' => 52500])->assertSessionHasNoErrors();
        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-12-05', 'odometer' => 52000])
            ->assertSessionHasErrors(['odometer' => 'It read 52500 on 1 Dec 2026, so it can’t be lower.']);
        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-06-01', 'odometer' => 60000])
            ->assertSessionHasErrors(['odometer' => 'It read 52500 on 1 Dec 2026, so it can’t be higher.']);
        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-12-08', 'odometer' => 53000])->assertSessionHasErrors('read_on');

        $this->get(route('fleet.show', $van))->assertOk()->assertSeeInOrder(['52,500', '+11,500', '41,000'])->assertSee('Driven by Tom Achebe');

        $this->put(route('fleet.update', $van), ['registration' => 'LK70PRN', 'make_model' => 'Ford Transit', 'kind' => 'van', 'status' => 'sold'])->assertSessionHasNoErrors();
        $this->get(route('fleet.index', ['tab' => 'due']))->assertOk()->assertDontSee('LK70PRN');

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($tom)->get(route('fleet.index'))->assertForbidden();
    }

    public function test_a_second_reading_on_the_same_day_is_checked_against_the_first(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('fleet.view', 'fleet.edit')->create();
        $van = Vehicle::factory()->create();

        $this->actingAs($manager)->post(route('fleet.readings.store', $van), ['read_on' => '2026-12-01', 'odometer' => 52500])->assertSessionHasNoErrors();
        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-12-01', 'odometer' => 52400])
            ->assertSessionHasErrors(['odometer' => 'It read 52500 on 1 Dec 2026, so it can’t be lower.']);
        $this->post(route('fleet.readings.store', $van), ['read_on' => '2026-12-01', 'odometer' => 52600])->assertSessionHasNoErrors();
    }
}
