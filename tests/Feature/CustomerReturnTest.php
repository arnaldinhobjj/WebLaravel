<?php

namespace Tests\Feature;

use App\Models\CustomerReturn;
use App\Models\StockItem;
use App\Models\Tag;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_return_is_expected_received_settled_and_put_back_into_stock(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $bolts = StockItem::factory()->create(['name' => 'M12 anchor bolt', 'sku' => 'BOLT-M12', 'unit' => 'each']);
        $main = Warehouse::factory()->create(['name' => 'Main store']);
        $stores = User::factory()->withPermissions('customer_returns.view', 'customer_returns.create', 'customer_returns.edit', 'stock.view')->create(['name' => 'Tom Achebe']);

        $this->actingAs($stores)->post(route('customer-returns.store'), ['customer' => 'Greenway Builders', 'reason' => 'wrong', 'quantity' => 40])
            ->assertSessionHasErrors(['item' => 'Say what’s coming back, or pick the stock item.']);
        $response = $this->post(route('customer-returns.store'), ['customer' => 'Greenway Builders', 'order_reference' => 'SO-10442', 'reason' => 'wrong', 'stock_item_id' => $bolts->id, 'quantity' => 40]);
        $return = CustomerReturn::sole();
        $response->assertSessionHas('status', "Recorded {$return->number()}. Mark it received when it arrives.");
        $this->assertSame(['M12 anchor bolt (BOLT-M12)', 'expected'], [$return->item, $return->status]);
        $this->post(route('customer-returns.settle', $return), ['condition' => 'resaleable', 'outcome' => 'refund', 'refund' => '10'])->assertStatus(409);

        $this->travelTo('2026-12-28 10:00:00');
        $this->get(route('customer-returns.index'))->assertOk()->assertSeeInOrder(['Expected', '1', 'To inspect', '0', 'Late', '1', $return->number(), 'Greenway Builders', 'Order SO-10442', '40 × M12 anchor bolt', 'Wrong item sent', 'late']);
        $this->post(route('customer-returns.receive', $return), ['received_on' => '2026-12-29'])->assertSessionHasErrorsIn('receive', ['received_on' => 'That day hasn’t come yet.']);
        $this->post(route('customer-returns.receive', $return), ['received_on' => '2026-12-27'])->assertSessionHas('status', 'Received. Inspect it and settle it with the customer.');
        $this->post(route('customer-returns.receive', $return), ['received_on' => '2026-12-27'])->assertStatus(409);

        $this->post(route('customer-returns.settle', $return), ['condition' => 'resaleable', 'outcome' => 'refund'])
            ->assertSessionHasErrorsIn('settle', ['refund' => 'Say how much was refunded.', 'warehouse_id' => 'Pick where it goes back into stock.']);
        $this->post(route('customer-returns.settle', $return), ['condition' => 'damaged', 'outcome' => 'rejected'])
            ->assertSessionHasErrorsIn('settle', ['closing_note' => 'Say why the return was refused.']);
        $this->post(route('customer-returns.settle', $return), ['condition' => 'resaleable', 'outcome' => 'refund', 'refund' => '18.00', 'warehouse_id' => $main->id])
            ->assertSessionHas('status', 'Settled. 40 put back into stock.');
        $this->assertSame(['closed', 1800, $main->id, $stores->id], [$return->refresh()->status, $return->refund_cents, $return->restocked_warehouse_id, $return->inspected_by_id]);
        $this->assertSame(40, $bolts->levels()->where('warehouse_id', $main->id)->value('quantity'));
        $this->assertSame("Customer return {$return->number()}", $bolts->movements()->first()->reason);
        $this->get(route('customer-returns.show', $return))->assertSeeInOrder(['As new, can be sold again', 'back in stock at Main store', 'Refunded', '£18.00', 'Tom Achebe']);
        $this->get(route('customer-returns.index', ['tab' => 'closed']))->assertSeeInOrder(['Refunded this month', '£18.00']);
    }

    public function test_damaged_goods_stay_out_of_stock_and_only_editors_settle(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $item = StockItem::factory()->create();
        $return = CustomerReturn::create(['customer' => 'Hillside Clinic', 'reason' => 'faulty', 'item' => 'Filter', 'stock_item_id' => $item->id, 'quantity' => 1, 'status' => 'received', 'received_on' => today()]);

        $this->actingAs(User::factory()->create())->get(route('customer-returns.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('customer_returns.view')->create())->get(route('customer-returns.show', $return))->assertOk()->assertDontSee('Inspect and settle');
        $this->post(route('customer-returns.settle', $return), ['condition' => 'scrap', 'outcome' => 'replacement'])->assertForbidden();

        $this->actingAs(User::factory()->withPermissions('customer_returns.view', 'customer_returns.edit')->create())
            ->post(route('customer-returns.settle', $return), ['condition' => 'scrap', 'outcome' => 'replacement'])->assertSessionHas('status', 'Settled.');
        $this->assertSame([null, 0], [$return->refresh()->restocked_warehouse_id, $item->levels()->count()]);
    }

    public function test_goods_repaired_and_sent_back_or_refused_do_not_go_into_stock(): void
    {
        $item = StockItem::factory()->create();
        $main = Warehouse::factory()->create();
        $repaired = CustomerReturn::create(['customer' => 'Hillside Clinic', 'reason' => 'faulty', 'item' => 'Pump', 'stock_item_id' => $item->id, 'quantity' => 3, 'status' => 'received', 'received_on' => today()]);
        $refused = CustomerReturn::create(['customer' => 'Riverside Café', 'reason' => 'unwanted', 'item' => 'Pump', 'stock_item_id' => $item->id, 'quantity' => 2, 'status' => 'received', 'received_on' => today()]);
        $this->actingAs(User::factory()->withPermissions('customer_returns.view', 'customer_returns.edit')->create());

        $this->post(route('customer-returns.settle', $repaired), ['condition' => 'resaleable', 'outcome' => 'repair'])->assertSessionHasNoErrors()->assertSessionHas('status', 'Settled.');
        $this->post(route('customer-returns.settle', $refused), ['condition' => 'resaleable', 'outcome' => 'rejected', 'closing_note' => 'Opened and used.', 'warehouse_id' => $main->id])
            ->assertSessionHas('status', 'Settled.');

        $this->assertSame([null, null], [$repaired->refresh()->restocked_warehouse_id, $refused->refresh()->restocked_warehouse_id]);
        $this->assertSame(0, $item->levels()->count());
        $this->assertSame(0, $item->movements()->count());
    }
}
