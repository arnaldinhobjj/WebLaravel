<?php

namespace Tests\Feature;

use App\Models\StockItem;
use App\Models\Stocktake;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_scanned_sku_opens_its_item_and_anything_else_searches(): void
    {
        $user = User::factory()->withPermissions('stock.view')->create();
        Warehouse::factory()->create();
        $ties = StockItem::factory()->create(['sku' => 'TIE-300', 'name' => 'Cable ties']);
        StockItem::factory()->create(['sku' => 'TIE-3000', 'name' => 'Long cable ties']);

        $this->actingAs($user)->get(route('stock.index', ['q' => 'tie-300', 'scan' => 1]))->assertRedirect(route('stock.show', $ties));
        $this->get(route('stock.index', ['q' => 'TIE', 'scan' => 1]))->assertOk()->assertSee('Long cable ties');
        $this->get(route('stock.index', ['q' => 'TIE-300']))->assertOk();
        $this->get(route('stock.index'))->assertSee('data-scan="lookup"', false);
    }

    public function test_stocktakes_can_be_counted_by_scanning_and_shelf_labels_carry_the_sku(): void
    {
        $storekeeper = User::factory()->withPermissions('stock.view', 'stock.adjust')->create();
        $main = Warehouse::factory()->create();
        $ties = StockItem::factory()->create(['sku' => 'TIE-300', 'name' => 'Cable ties']);
        $ties->record('in', $main->id, 10, null, null, null);
        $this->actingAs($storekeeper)->post(route('stock.stocktakes.store'), ['warehouse_id' => $main->id]);

        $this->get(route('stock.stocktakes.show', Stocktake::sole()))
            ->assertSee('data-scan="count"', false)->assertSee('data-sku="TIE-300"', false);

        $this->get(route('stock.labels'))->assertOk()->assertSee('TIE-300')->assertSee('<svg', false);
    }
}
