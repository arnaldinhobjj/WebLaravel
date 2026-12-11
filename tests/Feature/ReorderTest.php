<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_stock_less_what_is_on_order_is_raised_as_one_draft_per_supplier(): void
    {
        $nordic = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $blocked = Supplier::factory()->create(['name' => 'Acme Hardware', 'status' => 'blocked']);
        $store = Warehouse::factory()->create();
        $make = function (string $name, ?Supplier $supplier, int $min, int $reorder, int $onHand, ?int $priceCents = null) use ($store): StockItem {
            $item = StockItem::factory()->create(['name' => $name, 'supplier_id' => $supplier?->id, 'min_level' => $min, 'reorder_quantity' => $reorder, 'unit_price_cents' => $priceCents]);
            StockLevel::create(['stock_item_id' => $item->id, 'warehouse_id' => $store->id, 'quantity' => $onHand]);

            return $item;
        };
        $bolts = $make('Anchor bolts', $nordic, 100, 50, 20, 45);
        $plugs = $make('Wall plugs', $nordic, 200, 100, 150, 2);
        $washers = $make('Washers', $nordic, 50, 25, 10);
        $hinges = $make('Hinges', $blocked, 10, 5, 2);
        $mystery = $make('Mystery widget', null, 5, 5, 0);
        $make('Gloves', $nordic, 10, 10, 30);
        $buyer = User::factory()->withPermissions('stock.view', 'purchase_orders.view', 'purchase_orders.create')->create();

        // Washers are already on an approved order, enough to cover them.
        $open = PurchaseOrder::factory()->create(['supplier_id' => $nordic->id, 'status' => 'approved']);
        $open->replaceLines([['description' => 'Washers', 'stock_item_id' => $washers->id, 'quantity' => 60, 'unit_price_cents' => 10]]);

        $this->actingAs($buyer)->get(route('stock.reorder.index'))->assertOk()
            ->assertSeeInOrder(['Acme Hardware', 'Blocked', 'Hinges', 'can’t be ordered from while blocked'])
            ->assertSeeInOrder(['Nordic Fixings', 'about £38.00', 'Anchor bolts', '20', 'of 100', 'value="80"', 'Wall plugs', '150', 'of 200', 'value="100"', 'Raise a draft order'])
            ->assertSeeInOrder(['No supplier set', 'Mystery widget', 'Already on order', 'Washers', '60'])
            ->assertDontSee('Gloves');

        $this->post(route('stock.reorder.store'), ['supplier_id' => $nordic->id, 'items' => [$bolts->id => ['quantity' => 80], $plugs->id => ['quantity' => 100]]])
            ->assertSessionHasErrorsIn('supplier'.$nordic->id, ['items' => 'Tick at least one item to order.']);
        $this->post(route('stock.reorder.store'), ['supplier_id' => $blocked->id, 'items' => [$hinges->id => ['include' => 1, 'quantity' => 8]]])
            ->assertSessionHasErrorsIn('supplier'.$blocked->id, ['items' => 'Acme Hardware is blocked, so nothing can be ordered from them.']);
        $this->post(route('stock.reorder.store'), ['supplier_id' => $nordic->id, 'items' => [$mystery->id => ['include' => 1, 'quantity' => 5]]])->assertStatus(422);
        $tooMany = collect(range(1, PurchaseOrder::MAX_LINES + 1))->mapWithKeys(fn (int $n): array => [$n + 10000 => ['include' => 1, 'quantity' => 1]])->all();
        $this->post(route('stock.reorder.store'), ['supplier_id' => $nordic->id, 'items' => $tooMany])
            ->assertSessionHasErrorsIn('supplier'.$nordic->id, ['items' => 'Tick up to 30 items for one order; order the rest on a second one.']);

        $this->post(route('stock.reorder.store'), ['supplier_id' => $nordic->id, 'items' => [$bolts->id => ['include' => 1, 'quantity' => 120], $plugs->id => ['quantity' => 100]]])
            ->assertSessionHas('status', fn (string $status): bool => str_ends_with($status, 'saved as a draft with 1 item. Check the prices and submit it.'));
        $order = PurchaseOrder::latest('id')->first();
        $this->assertSame(['Restock: Anchor bolts', 'draft', $nordic->id, $buyer->id, 5400], [$order->title, $order->status, $order->supplier_id, $order->requested_by_id, $order->total_cents]);
        $this->assertSame([[$bolts->id, 120]], $order->lines->map(fn ($line): array => [$line->stock_item_id, $line->quantity])->all());

        // The draft now covers the bolts, so they move to "Already on order".
        $this->get(route('stock.reorder.index'))->assertSeeInOrder(['Nordic Fixings', 'Wall plugs', 'Already on order', 'Anchor bolts', '120']);
    }

    public function test_raising_an_order_needs_purchase_order_permission(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $nordic = Supplier::factory()->create();
        $item = StockItem::factory()->create(['supplier_id' => $nordic->id]);

        $this->actingAs(User::factory()->create())->get(route('stock.reorder.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('stock.view')->create())->get(route('stock.reorder.index'))->assertOk()->assertSee($item->name)->assertDontSee('Raise a draft order');
        $this->post(route('stock.reorder.store'), ['supplier_id' => $nordic->id, 'items' => [$item->id => ['include' => 1, 'quantity' => 5]]])->assertForbidden();
    }
}
