<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Equipment;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
