<?php

namespace Tests\Feature;

use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\Stocktake;
use App\Models\Tag;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StocktakeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_warehouse_is_counted_and_the_differences_applied(): void
    {
        $storekeeper = User::factory()->withPermissions('stock.view', 'stock.adjust')->create();
        $main = Warehouse::factory()->create(['name' => 'Main store']);
        $van = Warehouse::factory()->create();
        $bolts = StockItem::factory()->create(['name' => 'M8 bolts']);
        $filters = StockItem::factory()->create(['name' => 'Air filters']);
        $gloves = StockItem::factory()->create(['name' => 'Gloves']);
        $bolts->record('in', $main->id, 100, null, null, null);
        $filters->record('in', $main->id, 12, null, null, null);
        $filters->record('in', $van->id, 4, null, null, null);

        $this->actingAs($storekeeper)->post(route('stock.stocktakes.store'), ['warehouse_id' => $main->id])->assertSessionHasNoErrors();
        $stocktake = Stocktake::sole();
        $this->post(route('stock.stocktakes.store'), ['warehouse_id' => $main->id])->assertSessionHasErrors(['warehouse_id' => 'Main store is already being counted.']);
        $this->assertSame([100, 12, 0], collect([$bolts, $filters, $gloves])->map(fn (StockItem $item): int => $stocktake->lines()->where('stock_item_id', $item->id)->value('expected'))->all());

        $line = fn (StockItem $item): int => $stocktake->lines()->where('stock_item_id', $item->id)->value('id');
        $this->put(route('stock.stocktakes.update', $stocktake), ['counted' => [$line($bolts) => -1]])->assertSessionHasErrors();
        $this->put(route('stock.stocktakes.update', $stocktake), ['counted' => [$line($bolts) => 97, $line($filters) => 12, $line($gloves) => '']])->assertSessionHas('status', 'Counts saved.');
        $this->get(route('stock.stocktakes.show', $stocktake))->assertSee('2 of 3 items counted · 1 with a difference')->assertSee('−3');

        $this->put(route('stock.stocktakes.update', $stocktake), ['counted' => [$line($gloves) => 5], 'then' => 'apply'])->assertSessionHas('status', 'Applied. 2 levels changed in Main store.');
        $this->assertSame([97, 12, 5, 4], [
            StockLevel::where(['stock_item_id' => $bolts->id, 'warehouse_id' => $main->id])->value('quantity'),
            StockLevel::where(['stock_item_id' => $filters->id, 'warehouse_id' => $main->id])->value('quantity'),
            StockLevel::where(['stock_item_id' => $gloves->id, 'warehouse_id' => $main->id])->value('quantity'),
            StockLevel::where(['stock_item_id' => $filters->id, 'warehouse_id' => $van->id])->value('quantity'),
        ]);
        $this->assertSame('Stocktake #'.$stocktake->id, $bolts->movements()->latest('id')->value('reason'));
        $this->post(route('stock.stocktakes.apply', $stocktake))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('stock.view')->create();
        $this->actingAs($viewer)->get(route('stock.stocktakes.show', $stocktake))->assertOk()->assertDontSee('Save counts');
        $this->post(route('stock.stocktakes.store'), ['warehouse_id' => $van->id])->assertForbidden();
    }

    public function test_a_stocktake_applied_meanwhile_is_not_marked_cancelled(): void
    {
        $storekeeper = User::factory()->withPermissions('stock.view', 'stock.adjust')->create();
        $this->actingAs($storekeeper)->post(route('stock.stocktakes.store'), ['warehouse_id' => Warehouse::factory()->create()->id]);
        $stocktake = Stocktake::sole();

        $this->meanwhileOnceLoaded(Stocktake::class, fn (Stocktake $loaded) => Stocktake::whereKey($loaded->id)->update(['status' => 'applied']));
        $this->post(route('stock.stocktakes.cancel', $stocktake))->assertStatus(409);

        $this->assertSame('applied', $stocktake->fresh()->status);
    }
}
