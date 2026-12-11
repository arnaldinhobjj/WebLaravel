<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Equipment;
use App\Models\PurchaseOrder;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AssetReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_is_totalled_at_cost_and_straight_line_book_value(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $warehouse = Building::create(['name' => 'Warehouse B', 'code' => 'WB']);
        $forklift = Equipment::factory()->create(['name' => 'Forklift', 'category' => 'plant', 'building_id' => $warehouse->id, 'purchased_on' => '2021-12-04', 'purchase_cost_cents' => 1_000_000]);
        $laptop = Equipment::factory()->create(['name' => 'Laptop', 'category' => 'it', 'purchased_on' => '2026-12-04', 'purchase_cost_cents' => 120_000]);
        $drill = Equipment::factory()->create(['name' => 'Old drill', 'category' => 'tools', 'building_id' => $warehouse->id, 'purchased_on' => '2021-01-01', 'purchase_cost_cents' => 15_000]);
        Equipment::factory()->create(['name' => 'Ladder', 'category' => 'tools', 'purchase_cost_cents' => null]);
        Equipment::factory()->create(['name' => 'Scrapped van', 'category' => 'vehicles', 'status' => 'retired', 'purchased_on' => '2026-01-01', 'purchase_cost_cents' => 2_000_000]);

        $this->assertSame([500_000, 120_000, 0], [$forklift->bookValueCents(), $laptop->bookValueCents(), $drill->bookValueCents()]);

        $finance = User::factory()->withPermissions('reports.assets', 'equipment.view')->create();
        $this->actingAs($finance)->get(route('reports.assets'))->assertOk()
            ->assertSeeInOrder(['Equipment', '4', '1 retired not counted', 'Cost', '£11,350.00', '1 without a cost or purchase date', 'Book value', '£6,200.00', '55% of cost', 'Written off', '1'])
            ->assertSeeInOrder(['By category', 'Plant and machinery', '10 years', '£10,000.00', '£5,000.00', '50%'])
            ->assertSeeInOrder(['By building', 'Warehouse B (WB)', '2', '£10,150.00', '£5,000.00'])
            ->assertSeeInOrder(['Written off, still here', $drill->label()])
            ->assertDontSee('Scrapped van');

        $csv = $this->get(route('reports.assets.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("{$forklift->asset_tag},Forklift,\"Plant and machinery\",\"In use\",\"Warehouse B (WB)\",2021-12-04,10000.00,10,5000.00,", $csv);
        $this->assertStringNotContainsString('Scrapped van', $csv);

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->withPermissions('equipment.view')->create())->get(route('reports.assets'))->assertForbidden();
    }

    public function test_depreciation_schedule_writes_down_to_the_residual_and_counts_disposals(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $forklift = Equipment::factory()->create(['name' => 'Forklift', 'category' => 'plant', 'purchased_on' => '2021-12-04', 'purchase_cost_cents' => 1_000_000, 'residual_cents' => 200_000]);
        $printer = Equipment::factory()->create(['name' => 'Printer', 'category' => 'it', 'purchased_on' => '2020-06-01', 'purchase_cost_cents' => 100_000, 'residual_cents' => 10_000]);
        $laptop = Equipment::factory()->create(['name' => 'Laptop', 'category' => 'it', 'purchased_on' => '2026-03-01', 'purchase_cost_cents' => 150_000, 'useful_life_years' => 5]);
        $scrubber = Equipment::factory()->create(['name' => 'Floor scrubber', 'category' => 'plant', 'status' => 'retired', 'purchased_on' => '2018-01-01', 'purchase_cost_cents' => 420_000, 'disposed_on' => '2026-06-30', 'disposal_cents' => 50_000]);
        $saw = Equipment::factory()->create(['name' => 'Mitre saw', 'category' => 'tools', 'status' => 'retired', 'purchased_on' => '2022-01-01', 'purchase_cost_cents' => 20_000, 'disposed_on' => '2025-05-01']);
        Equipment::factory()->create(['name' => 'Old van', 'category' => 'vehicles', 'status' => 'retired', 'purchased_on' => '2025-01-01', 'purchase_cost_cents' => 2_000_000]);

        $this->assertSame([600_000, 10_000, 5], [$forklift->bookValueCents(), $printer->bookValueCents(), $laptop->usefulLifeYears()]);
        $this->assertSame(1_000_000, $forklift->bookValueCents(Carbon::parse('2021-12-04')));
        $this->assertTrue($printer->isFullyDepreciated());
        $this->assertSame(50_000 - $scrubber->bookValueCents(Carbon::parse('2026-06-30')), $scrubber->disposalGainCents());

        $yearEnd = Carbon::parse('2025-12-31');
        $opening = $forklift->bookValueCents($yearEnd) + 10_000 + $scrubber->bookValueCents($yearEnd);
        $disposals = $scrubber->bookValueCents(Carbon::parse('2026-06-30'));
        $closing = 600_000 + 10_000 + $laptop->bookValueCents();
        $money = fn (int $cents): string => PurchaseOrder::money($cents);

        $finance = User::factory()->withPermissions('reports.assets', 'equipment.view')->create();
        $this->actingAs($finance)->get(route('reports.assets'))->assertOk()
            ->assertSeeInOrder(['Written off, still here', $printer->label()])
            ->assertSeeInOrder(['Depreciation in 2026', '1 retired item without a disposal date is left out.', '31 Dec 2025', 'Bought', 'Written off', 'Disposed of', '4 Dec 2026'])
            ->assertSeeInOrder(['IT', $money(10_000), $money(150_000)])
            ->assertSeeInOrder(['Total', $money($opening), $money(150_000), $money($opening + 150_000 - $disposals - $closing), $money($disposals), $money($closing)])
            ->assertSeeInOrder(['Disposed of in 2026', $scrubber->label(), '30 Jun 2026', $money($disposals), $money(50_000), '−'.$money($disposals - 50_000)])
            ->assertDontSee('Old van')
            ->assertDontSee($saw->label());

        $this->get(route('reports.assets', ['year' => 2025]))->assertOk()
            ->assertSeeInOrder(['Depreciation in 2025', '31 Dec 2024', '31 Dec 2025'])
            ->assertSeeInOrder(['Disposed of in 2025', $saw->label(), '1 May 2025', $money(0)]);
        $this->get(route('reports.assets', ['year' => 1999]))->assertOk()->assertSee('Depreciation in 2026');
    }

    public function test_only_retired_equipment_is_disposed_of_and_the_residual_stays_under_the_cost(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $scrubber = Equipment::factory()->create(['asset_tag' => 'FV-0009', 'name' => 'Floor scrubber', 'category' => 'plant', 'status' => 'in_use']);
        $form = ['asset_tag' => 'FV-0009', 'name' => 'Floor scrubber', 'category' => 'plant', 'status' => 'in_use', 'purchased_on' => '2018-01-01', 'purchase_cost' => '4,200.00'];
        $this->actingAs(User::factory()->withPermissions('equipment.view', 'equipment.edit')->create());

        $this->put(route('equipment.update', $scrubber), [...$form, 'disposed_on' => '2026-06-30'])->assertSessionHasErrors(['disposed_on' => 'Only retired equipment can be disposed of: set the status to Retired.']);
        $this->put(route('equipment.update', $scrubber), [...$form, 'residual' => '5000'])->assertSessionHasErrors(['residual' => 'The residual value can’t be more than the cost.']);
        $this->put(route('equipment.update', $scrubber), [...$form, 'status' => 'retired', 'disposal_proceeds' => '500'])->assertSessionHasErrors(['disposed_on' => 'Say when it was sold.']);
        $this->put(route('equipment.update', $scrubber), [...$form, 'status' => 'retired', 'disposed_on' => '2026-12-05'])->assertSessionHasErrors('disposed_on');

        $this->put(route('equipment.update', $scrubber), [...$form, 'status' => 'retired', 'useful_life_years' => '8', 'residual' => '200', 'disposed_on' => '2026-06-30', 'disposal_proceeds' => '500'])->assertSessionHasNoErrors();
        $scrubber->refresh();
        $this->assertSame([8, 20_000, '2026-06-30', 50_000], [$scrubber->usefulLifeYears(), $scrubber->residual_cents, $scrubber->disposed_on->toDateString(), $scrubber->disposal_cents]);
        $this->get(route('equipment.show', $scrubber))->assertOk()->assertSeeInOrder(['Book value', '£200.00 when disposed of', '8-year life to £200.00', 'Disposed of', '30 Jun 2026 for £500.00']);
    }
}
