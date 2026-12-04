<?php

namespace Tests\Feature;

use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    public function test_movements_update_the_levels_and_low_stock_can_be_reordered(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $storekeeper = User::factory()->withPermissions('stock.view', 'stock.adjust', 'purchase_orders.view', 'purchase_orders.create')->create();
        $main = Warehouse::factory()->create(['name' => 'Main store', 'code' => 'MAIN']);
        $van = Warehouse::factory()->create(['name' => 'Van', 'code' => 'VAN1']);
        $supplier = Supplier::factory()->create(['name' => 'Nordic Fixings', 'status' => 'approved']);
        $ties = StockItem::factory()->create(['sku' => 'TIE-300', 'name' => 'Cable ties', 'unit' => 'pack', 'min_level' => 10, 'reorder_quantity' => 4, 'supplier_id' => $supplier->id, 'unit_price_cents' => 350]);
        StockItem::factory()->create(['name' => 'Bolts', 'min_level' => 0]);

        $this->actingAs($storekeeper)->post(route('stock.move', $ties), ['kind' => 'in', 'warehouse_id' => $main->id, 'quantity' => 12])
            ->assertSessionHas('status', 'Received 12 into MAIN.');
        $this->post(route('stock.move', $ties), ['kind' => 'move', 'warehouse_id' => $main->id, 'to_warehouse_id' => $van->id, 'quantity' => 5]);
        $this->post(route('stock.move', $ties), ['kind' => 'out', 'warehouse_id' => $main->id, 'quantity' => 8, 'reason' => 'Rewiring'])
            ->assertSessionHasErrors(['quantity' => 'There are only 7 pack in Main store.']);
        $this->post(route('stock.move', $ties), ['kind' => 'out', 'warehouse_id' => $main->id, 'quantity' => 2])->assertSessionHasErrors('reason');
        $this->post(route('stock.move', $ties), ['kind' => 'move', 'warehouse_id' => $van->id, 'to_warehouse_id' => $van->id, 'quantity' => 1])->assertSessionHasErrors('to_warehouse_id');
        $this->post(route('stock.move', $ties), ['kind' => 'count', 'warehouse_id' => $main->id, 'quantity' => 3, 'reason' => 'Shelf count'])
            ->assertSessionHas('status', 'Counted 3 in MAIN (−4). Cable ties is now below its minimum of 10.');

        $this->assertSame([3, 5], [$ties->levels()->where('warehouse_id', $main->id)->value('quantity'), $ties->levels()->where('warehouse_id', $van->id)->value('quantity')]);
        $this->assertSame(['in', 'move', 'count'], StockMovement::orderBy('id')->pluck('kind')->all());

        $this->get(route('stock.index', ['tab' => 'low']))->assertSee('Cable ties')->assertDontSee('Bolts');
        $this->get(route('stock.index', ['warehouse' => $van->id]))->assertSee('Cable ties')->assertDontSee('Bolts');
        $this->get(route('stock.show', $ties))->assertSee('Moved 5 from MAIN to VAN1')->assertSee(route('purchase-orders.create', ['stock_item' => $ties->id]));
        $this->get(route('purchase-orders.create', ['stock_item' => $ties->id]))
            ->assertSee('Restock: Cable ties')->assertSee('Cable ties (TIE-300)')->assertSee('value="4"', false)->assertSee('value="3.50"', false)
            ->assertSee('<option value="'.$supplier->id.'" selected', false);

        $csv = $this->get(route('stock.export'))->streamedContent();
        $this->assertStringStartsWith("SKU,Item,Unit,\"On hand\",MAIN,VAN1,Minimum,Low,Supplier\n", $csv);
        $this->assertStringContainsString("\nTIE-300,\"Cable ties\",pack,8,3,5,10,yes,\"Nordic Fixings\"\n", $csv);

        $looker = User::factory()->withPermissions('stock.view')->create();
        $this->actingAs($looker)->post(route('stock.move', $ties), ['kind' => 'in', 'warehouse_id' => $main->id, 'quantity' => 1])->assertForbidden();
        $this->get(route('stock.show', $ties))->assertOk()->assertDontSee('What happened');
    }

    public function test_items_and_warehouses_are_kept_while_they_hold_stock_or_history(): void
    {
        $manager = User::factory()->withPermissions('stock.view', 'stock.create', 'stock.edit', 'stock.delete', 'stock.adjust')->create();

        $this->actingAs($manager)->post(route('stock.warehouses.store'), ['name' => 'Main store', 'code' => ' main '])->assertSessionHasNoErrors();
        $main = Warehouse::sole();
        $this->assertSame('MAIN', $main->code);
        $this->post(route('stock.warehouses.store'), ['name' => 'Other', 'code' => 'MAIN'])->assertSessionHasErrors('code');
        $this->put(route('stock.warehouses.update', $main), ['name' => 'Main store', 'code' => 'no spaces'])->assertSessionHasErrors('code', null, 'warehouse'.$main->id);

        $this->post(route('stock.store'), ['sku' => 'BOLT-M12', 'name' => 'Anchor bolt', 'unit' => 'each', 'min_level' => 10, 'reorder_quantity' => 50, 'unit_price' => '0.45'])->assertSessionHasNoErrors();
        $bolt = StockItem::sole();
        $this->assertSame(45, $bolt->unit_price_cents);
        $this->post(route('stock.store'), ['sku' => 'BOLT-M12', 'name' => 'Again', 'unit' => 'each', 'min_level' => 0, 'reorder_quantity' => 0])->assertSessionHasErrors(['sku' => 'Another item already has this SKU.']);

        $bolt->record('in', $main->id, 3, null, null, $manager);
        $this->delete(route('stock.destroy', $bolt))->assertSessionHas('status', 'There are still 3 each of Anchor bolt in stock. Take them out or count them to zero first.');
        $this->delete(route('stock.warehouses.destroy', $main))->assertSessionHas('status', 'Main store has stock history, so it stays on record.');

        $bolt->record('count', $main->id, 0, null, 'Written off', $manager);
        $this->delete(route('stock.destroy', $bolt))->assertRedirect(route('stock.index'));
        $this->assertModelMissing($bolt);
        $this->delete(route('stock.warehouses.destroy', $main))->assertRedirect(route('stock.warehouses.index'));
        $this->assertModelMissing($main);
    }
}
