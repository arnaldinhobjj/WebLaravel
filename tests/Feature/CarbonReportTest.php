<?php

namespace Tests\Feature;

use App\Models\ExpenseClaim;
use App\Models\FgasUnit;
use App\Models\FuelFillUp;
use App\Models\Meter;
use App\Models\MileageJourney;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WasteCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CarbonReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_carbon_report_adds_up_emissions_by_scope_from_the_registers(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $reader = User::factory()->withPermissions('reports.carbon')->create();

        $meter = fn (string $utility, string $unit, array $readings) => tap(Meter::create(['name' => ucfirst($utility).' main', 'utility' => $utility, 'unit' => $unit, 'read_every_days' => 30]),
            fn (Meter $meter) => collect($readings)->each(fn (float $value, string $on) => $meter->readings()->create(['read_on' => $on, 'value' => $value])));
        // 3,000 kWh in November; 310 m³ of gas over December 2025, 21 days of it inside the last 12 months.
        $meter('electricity', 'kWh', ['2026-11-01' => 1000, '2026-12-01' => 4000]);
        $meter('gas', 'm³', ['2025-12-01' => 0, '2026-01-01' => 310]);
        $meter('water', 'gallons', ['2026-01-01' => 0, '2026-02-01' => 500]);

        $vehicle = fn (string $kind) => Vehicle::create(['registration' => strtoupper($kind).' 1', 'make_model' => 'Any', 'kind' => $kind, 'status' => 'active']);
        $car = $vehicle('car');
        $van = $vehicle('van');
        FuelFillUp::create(['vehicle_id' => $car->id, 'filled_on' => '2026-06-01', 'litres' => 40, 'cost_cents' => 6000, 'full_tank' => true]);
        FuelFillUp::create(['vehicle_id' => $van->id, 'filled_on' => '2026-06-02', 'litres' => 100, 'cost_cents' => 15000, 'full_tank' => true]);
        FuelFillUp::create(['vehicle_id' => $van->id, 'filled_on' => '2025-12-01', 'litres' => 500, 'cost_cents' => 75000, 'full_tank' => true]);

        $unit = FgasUnit::create(['reference' => 'AC 1', 'name' => 'Server room', 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => 4.2]);
        $unit->checks()->create(['checked_on' => '2026-03-01', 'engineer' => 'CoolAir', 'leak_found' => true, 'repaired' => true, 'refilled_kg' => 1.5, 'notes' => 'Joint']);

        WasteCollection::create(['collected_on' => '2026-04-01', 'stream' => 'general', 'weight_kg' => 2000, 'contractor' => 'Bins Ltd']);
        WasteCollection::create(['collected_on' => '2026-04-01', 'stream' => 'cardboard', 'weight_kg' => 1000, 'contractor' => 'Bins Ltd']);

        $journey = fn (string $vehicle, float $miles, string $status) => MileageJourney::create([
            'user_id' => $reader->id, 'travelled_on' => '2026-05-01', 'from_place' => 'A', 'to_place' => 'B', 'purpose' => 'Visit', 'vehicle' => $vehicle, 'miles' => $miles,
            'expense_claim_id' => ExpenseClaim::create(['user_id' => $reader->id, 'spent_on' => '2026-05-01', 'category' => 'mileage', 'amount_cents' => 1, 'description' => 'Visit', 'status' => $status])->id,
        ]);
        $journey('car', 100, 'pending');
        $journey('motorcycle', 50, 'rejected');
        $journey('bicycle', 20, 'approved');

        // Scope 1: 429.54 gas + 83.38 petrol + 251.28 diesel + 3,132 refrigerant; scope 2: 621.15; scope 3: 934 + 21.3 + 27.11.
        $this->actingAs($reader)->get(route('reports.carbon'))->assertOk()
            ->assertSeeInOrder(['11 Dec 2025 to 10 Dec 2026', 'Total', '5.50 t', 'Scope 1: direct', '3.90 t', '71%', 'Scope 2: electricity', '0.62 t', '11%', 'Scope 3', '0.98 t', '18%'])
            ->assertSeeInOrder(['By source', '1', 'Refrigerant topped up (R410A)', '1.5 kg', '2,088', '3.13', '1', 'Gas', '210 m³', '2.04542', '0.43', '1', 'Fleet diesel', '100 litres', '2.51279', '0.25', '1', 'Fleet petrol', '40 litres', '0.08',
                '2', 'Electricity', '3,000 kWh', '0.20705', '0.62', '3', 'Waste not recycled', '2 tonnes', '467', '0.93', '3', 'Business mileage by car', '100 miles', '0.03', '3', 'Waste recycled', '1 tonnes', '0.02'])
            ->assertSeeInOrder(['Not counted:', 'Water main: readings in “gallons” can’t be converted.'])
            ->assertSeeInOrder(['By month', 'Dec 2025', '0.43', '0.00', '0.00', '0.43', 'Jan 2026', 'Mar 2026', '3.13', 'Nov 2026', '0.00', '0.62', '0.00', '0.62', 'Dec 2026'])
            ->assertDontSee('motorcycle');

        // December 2025 counts all of that month's gas and the big fill-up.
        $this->get(route('reports.carbon', ['period' => '2025']))->assertSeeInOrder(['1 Jan 2025 to 31 Dec 2025', 'Total', '1.89 t', 'Scope 1: direct', '1.89 t']);

        $csv = $this->get(route('reports.carbon.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("1,\"Refrigerant topped up (R410A)\",1.5,kg,2088,3.132\n", $csv);
        $this->assertStringContainsString("2,Electricity,3000,kWh,0.20705,0.621\n", $csv);

        $this->actingAs(User::factory()->create())->get(route('reports.carbon'))->assertForbidden();
    }

    public function test_a_top_up_keeps_its_refrigerant_after_the_unit_is_converted(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $keeper = User::factory()->withPermissions('fgas.view', 'fgas.edit', 'reports.carbon')->create();
        $this->actingAs($keeper)->post(route('fgas.store'), ['reference' => 'AC 1', 'name' => 'Server room', 'refrigerant' => 'R410A', 'charge_kg' => 4.2]);
        $unit = FgasUnit::sole();
        $this->post(route('fgas.checks.store', $unit), ['checked_on' => '2026-06-01', 'engineer' => 'CoolAir', 'result' => 'leak', 'repaired' => '1', 'refilled_kg' => 1, 'notes' => 'Joint remade'])->assertSessionHasNoErrors();

        // Converted to R32 later: the kilo put in back in June was still R410A.
        $this->put(route('fgas.update', $unit), ['reference' => 'AC 1', 'name' => 'Server room', 'refrigerant' => 'R32', 'charge_kg' => 4.2])->assertSessionHasNoErrors();
        $this->assertSame(675, $unit->fresh()->gwp);

        $this->assertStringContainsString("1,\"Refrigerant topped up (R410A)\",1,kg,2088,2.088\n", $this->get(route('reports.carbon.export'))->streamedContent());
        $this->get(route('fgas.index'))->assertSeeInOrder(['Topped up, last 12 months', '1.00 kg', '2.09 t CO2e']);
        $this->get(route('fgas.show', $unit))->assertSee('1.00 kg of R410A');
    }

    public function test_gas_metered_in_kwh_and_cubic_metres_stays_on_separate_rows(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $reader = User::factory()->withPermissions('reports.carbon')->create();
        foreach (['Boiler A' => ['kWh', 100], 'Boiler B' => ['m³', 10]] as $name => [$unit, $used]) {
            $meter = Meter::create(['name' => $name, 'utility' => 'gas', 'unit' => $unit, 'read_every_days' => 30]);
            $meter->readings()->create(['read_on' => '2026-11-01', 'value' => 0]);
            $meter->readings()->create(['read_on' => '2026-12-01', 'value' => $used]);
        }

        $csv = $this->actingAs($reader)->get(route('reports.carbon.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("1,Gas,10,m³,2.04542,0.02\n", $csv);
        $this->assertStringContainsString("1,Gas,100,kWh,0.1829,0.018\n", $csv);
        $this->assertStringNotContainsString('1,Gas,110,', $csv);
    }

    public function test_records_from_today_count_towards_the_last_12_months(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $reader = User::factory()->withPermissions('reports.carbon')->create();
        WasteCollection::create(['collected_on' => '2026-12-10', 'stream' => 'general', 'weight_kg' => 1000, 'contractor' => 'Bins Ltd']);
        FuelFillUp::create(['vehicle_id' => Vehicle::factory()->create(['kind' => 'van'])->id, 'filled_on' => '2026-12-10', 'litres' => 100, 'cost_cents' => 15000, 'full_tank' => true]);

        $csv = $this->actingAs($reader)->get(route('reports.carbon.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Waste not recycled', $csv);
        $this->assertStringContainsString('Fleet diesel', $csv);
    }
}
