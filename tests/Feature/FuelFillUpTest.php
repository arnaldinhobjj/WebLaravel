<?php

namespace Tests\Feature;

use App\Models\FuelFillUp;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FuelFillUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_drivers_log_fuel_and_the_vehicle_shows_mpg_and_monthly_spend(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $driver = User::factory()->withPermissions('fleet.view', 'fleet.check')->create();
        $other = User::factory()->withPermissions('fleet.view', 'fleet.check')->create();
        $van = Vehicle::factory()->create(['registration' => 'FV21VAN']);

        $this->actingAs($driver)->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-11-20', 'litres' => '50', 'cost' => '70.00', 'odometer' => 10000, 'full_tank' => '1'])
            ->assertSessionHas('status', 'Fill-up saved: 50 litres for £70.00.');
        $this->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-12-01', 'litres' => '20', 'cost' => '28.00', 'odometer' => 10200, 'full_tank' => '0']);
        $this->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-12-08', 'litres' => '25.46', 'cost' => '36.50', 'odometer' => 10400, 'full_tank' => '1']);
        $this->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-12-09', 'litres' => '10', 'cost' => '14', 'odometer' => 9000])
            ->assertSessionHasErrors(['odometer' => 'It read 10400 at the fill-up on 8 Dec 2026, so it can’t be lower.'], errorBag: 'fuel');
        $this->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-12-05', 'litres' => '10', 'cost' => '14', 'odometer' => 11000])
            ->assertSessionHasErrors(['odometer' => 'It read 10400 at the later fill-up on 8 Dec 2026, so it can’t be higher.'], errorBag: 'fuel');
        $this->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-12-10', 'litres' => '10', 'cost' => '14'])->assertSessionHasErrors('filled_on', errorBag: 'fuel');

        // 400 miles on 45.46 litres (exactly 10 gallons) since the last full tank.
        $this->assertSame([FuelFillUp::whereDate('filled_on', '2026-12-08')->value('id') => 40.0], FuelFillUp::milesPerGallon(FuelFillUp::all()));
        $this->get(route('fleet.show', $van))->assertOk()->assertSeeInOrder(['Average mpg', '40', 'Fuel this month', '£64.50'])->assertSee('Nov 2026');

        $fillUp = FuelFillUp::whereDate('filled_on', '2026-12-08')->sole();
        $this->actingAs($other)->delete(route('fleet.fuel.destroy', [$van, $fillUp]))->assertForbidden();
        $this->actingAs($driver)->delete(route('fleet.fuel.destroy', [$van, $fillUp]))->assertSessionHas('status', 'Fill-up removed.');
        $this->assertSame(2, FuelFillUp::count());

        $viewer = User::factory()->withPermissions('fleet.view')->create();
        $this->actingAs($viewer)->post(route('fleet.fuel.store', $van), ['filled_on' => '2026-12-09', 'litres' => '10', 'cost' => '14'])->assertForbidden();
    }

    public function test_overall_mpg_weighs_each_stretch_by_the_fuel_it_used(): void
    {
        $gallon = FuelFillUp::LITRES_PER_GALLON;
        $rows = [[1, '2026-11-01', 1000, 40], [2, '2026-11-10', 1100, 5 * $gallon], [3, '2026-11-30', 2000, 15 * $gallon]];
        $fillUps = new Collection(array_map(fn (array $row): FuelFillUp => (new FuelFillUp)->forceFill(['id' => $row[0], 'filled_on' => $row[1], 'odometer' => $row[2], 'litres' => $row[3], 'full_tank' => true]), $rows));

        $this->assertSame([2 => 20.0, 3 => 60.0], FuelFillUp::milesPerGallon($fillUps));
        $this->assertSame(50.0, FuelFillUp::overallMilesPerGallon($fillUps));
        $this->assertNull(FuelFillUp::overallMilesPerGallon($fillUps->take(1)));
    }
}
