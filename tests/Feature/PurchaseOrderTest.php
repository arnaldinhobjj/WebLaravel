<?php

namespace Tests\Feature;

use App\Mail\FortValeEmail;
use App\Models\PurchaseOrder;
use App\Models\SentEmail;
use App\Models\Shipment;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PurchaseOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $requester;

    private User $approver;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->travelTo('2026-12-04 10:00:00');
        $this->requester = User::factory()->withPermissions('purchase_orders.view', 'purchase_orders.create', 'purchase_orders.approve')->create(['name' => 'Alex Morgan', 'email' => 'alex@fortvale.test']);
        $this->approver = User::factory()->withPermissions('purchase_orders.view', 'purchase_orders.approve')->create(['name' => 'Priya Natarajan']);
        $this->supplier = Supplier::factory()->create(['name' => 'Nordic Fixings']);
    }

    public function test_an_order_is_drafted_submitted_rejected_fixed_approved_and_received(): void
    {
        $created = $this->actingAs($this->requester)->post(route('purchase-orders.store'), [
            'title' => 'Anchor bolts', 'supplier_id' => $this->supplier->id, 'needed_by' => '2026-12-10',
            'lines' => [
                ['description' => 'Wedge anchor box', 'quantity' => 2, 'unit_price' => '1,250.50'],
                ['description' => '', 'quantity' => '', 'unit_price' => ''],
                ['description' => 'Base plate', 'quantity' => 3, 'unit_price' => '12.5'],
            ],
        ]);

        $order = PurchaseOrder::sole();
        $created->assertSessionHas('status', "Purchase order #{$order->id} saved as a draft. Submit it when it’s ready.");
        $this->assertSame(['draft', 253850, 2], [$order->status, $order->total_cents, $order->lines()->count()]);
        $this->get(route('purchase-orders.show', $order))->assertSee('£2,538.50')->assertSee('Submit for approval')->assertDontSee('Your decision');

        $this->post(route('purchase-orders.move', [$order, 'submit']))->assertSessionHas('status', 'Submitted for approval.');
        $this->post(route('purchase-orders.move', [$order, 'approve']))->assertForbidden();
        $this->get(route('purchase-orders.show', $order))->assertSee('someone else has to approve it');

        $this->actingAs($this->approver)->post(route('purchase-orders.move', [$order, 'reject']))->assertSessionHasErrors('note');
        $this->post(route('purchase-orders.move', [$order, 'reject']), ['note' => 'Get a second quote.'])->assertSessionHas('status', "Rejected purchase order #{$order->id}.");
        Mail::assertSent(FortValeEmail::class, fn (FortValeEmail $mail) => $mail->hasTo('alex@fortvale.test')
            && $mail->emailSubject === "Purchase order #{$order->id} rejected"
            && str_contains($mail->text, 'Note: Get a second quote.')
            && str_contains($mail->text, 'Total: £2,538.50'));
        $this->assertSame('purchase', SentEmail::sole()->source);
        $this->get(route('purchase-orders.edit', $order))->assertForbidden();

        $this->actingAs($this->requester)->post(route('purchase-orders.move', [$order, 'reopen']));
        $this->put(route('purchase-orders.update', $order), [
            'title' => 'Anchor bolts', 'supplier_id' => $this->supplier->id, 'needed_by' => '',
            'lines' => [['description' => 'Wedge anchor box', 'quantity' => 1, 'unit_price' => '1199']],
        ])->assertSessionHas('status', 'Saved.');
        $this->assertSame([119900, null], [$order->fresh()->total_cents, $order->fresh()->needed_by]);
        $this->post(route('purchase-orders.move', [$order, 'submit']));

        $this->requester->update(['email_preferences' => ['purchase_order_decided' => false]]);
        $this->actingAs($this->approver)->post(route('purchase-orders.move', [$order, 'approve']))->assertSessionHas('status', "Approved purchase order #{$order->id}.");
        Mail::assertSentCount(1);
        $this->assertSame([$this->approver->id, 'approved'], [$order->fresh()->decided_by_id, $order->fresh()->status]);
        $this->post(route('purchase-orders.move', [$order, 'receive']))->assertForbidden();

        $this->actingAs($this->requester)->post(route('purchase-orders.move', [$order, 'receive']))->assertSessionHas('status', 'Marked as received.');
        $this->assertNotNull($order->fresh()->received_at);
        $this->post(route('purchase-orders.move', [$order, 'cancel']))->assertForbidden();
        $this->get(route('purchase-orders.show', $order))->assertSeeInOrder(['created it', 'submitted it for approval', 'rejected it', 'Get a second quote.', 'took it back to draft', 'approved it', 'marked it as received']);
    }

    public function test_lines_and_suppliers_are_checked(): void
    {
        $blocked = Supplier::factory()->blocked()->create(['name' => 'Cheapo Electrical']);
        $this->actingAs($this->requester);

        $this->post(route('purchase-orders.store'), ['title' => 'Cables', 'supplier_id' => $blocked->id, 'lines' => [['description' => 'Cable', 'quantity' => 1, 'unit_price' => '5']]])
            ->assertSessionHasErrors(['supplier_id' => 'Cheapo Electrical is Blocked, so it can’t be ordered from.']);
        $this->post(route('purchase-orders.store'), ['title' => 'Cables', 'supplier_id' => $this->supplier->id, 'lines' => [['description' => 'Cable', 'quantity' => 1, 'unit_price' => '5.999']]])
            ->assertSessionHasErrors('lines.0.unit_price');
        $this->post(route('purchase-orders.store'), ['title' => 'Cables', 'supplier_id' => $this->supplier->id, 'lines' => [['description' => 'Cable', 'quantity' => '', 'unit_price' => '']]])
            ->assertSessionHasErrors(['lines.0.quantity', 'lines.0.unit_price']);
        $this->post(route('purchase-orders.store'), ['title' => 'Cables', 'supplier_id' => $this->supplier->id, 'lines' => [['description' => '', 'quantity' => '', 'unit_price' => '']]])
            ->assertSessionHasErrors(['lines' => 'Add at least one line.']);
        $this->assertDatabaseCount('purchase_orders', 0);

        $order = PurchaseOrder::factory()->submitted()->create(['supplier_id' => $this->supplier->id]);
        $this->supplier->update(['status' => 'on_hold']);
        $this->actingAs($this->approver)->post(route('purchase-orders.move', [$order, 'approve']))->assertSessionHasErrors('note');
        $this->assertSame('submitted', $order->fresh()->status);
    }

    public function test_only_the_requester_or_an_editor_changes_a_draft(): void
    {
        $order = PurchaseOrder::factory()->create(['requested_by_id' => $this->requester->id, 'supplier_id' => $this->supplier->id]);
        $order->replaceLines([['description' => 'Widget', 'quantity' => 1, 'unit_price_cents' => 500]]);

        $this->actingAs($this->approver)->get(route('purchase-orders.edit', $order))->assertForbidden();
        $this->post(route('purchase-orders.move', [$order, 'submit']))->assertForbidden();
        $this->post(route('purchase-orders.notes.store', $order), ['body' => 'Which size?'])->assertSessionHas('status', 'Note added.');

        $editor = User::factory()->withPermissions('purchase_orders.view', 'purchase_orders.edit')->create();
        $this->actingAs($editor)->get(route('purchase-orders.edit', $order))->assertOk();
        $this->post(route('purchase-orders.move', [$order, 'cancel']))->assertSessionHas('status', 'Cancelled.');

        $this->actingAs(User::factory()->create())->get(route('purchase-orders.index'))->assertForbidden();
    }

    public function test_the_tabs_and_the_csv(): void
    {
        $theirs = PurchaseOrder::factory()->submitted()->create(['title' => 'Their radios', 'supplier_id' => $this->supplier->id]);
        PurchaseOrder::factory()->submitted()->create(['title' => 'My bolts', 'supplier_id' => $this->supplier->id, 'requested_by_id' => $this->requester->id]);
        PurchaseOrder::factory()->create(['title' => '=Old cancelled', 'status' => 'cancelled', 'supplier_id' => $this->supplier->id]);

        $this->actingAs($this->requester)->get(route('purchase-orders.index'))
            ->assertSee('Their radios')->assertSee('My bolts')->assertDontSee('Old cancelled')
            ->assertSee('Open orders: <strong>£400.00</strong>', false)->assertSee('1 waiting for you.');
        $this->get(route('purchase-orders.index', ['tab' => 'approve']))->assertSee('Their radios')->assertDontSee('My bolts');
        $this->get(route('purchase-orders.index', ['tab' => 'mine']))->assertSee('My bolts')->assertDontSee('Their radios');
        $this->get(route('purchase-orders.index', ['tab' => 'closed']))->assertSee('Old cancelled');
        $this->get(route('purchase-orders.index', ['q' => '#'.$theirs->id, 'tab' => 'all']))->assertSee('Their radios')->assertDontSee('My bolts');

        $csv = $this->get(route('purchase-orders.export'))->streamedContent();
        $this->assertStringContainsString("{$theirs->id},\"Their radios\",\"Nordic Fixings\",\"Waiting for approval\"", $csv);
        $this->assertStringContainsString("'=Old cancelled", $csv);
    }

    public function test_goods_are_booked_in_line_by_line_and_stock_lines_go_into_a_warehouse(): void
    {
        $this->requester->tags()->first()->update(['permissions' => ['purchase_orders.view', 'purchase_orders.create', 'stock.view']]);
        $ties = StockItem::factory()->create(['sku' => 'TIE-300', 'name' => 'Cable ties', 'unit' => 'pack']);
        $main = Warehouse::factory()->create(['name' => 'Main store']);

        $this->actingAs($this->requester)->get(route('purchase-orders.create', ['stock_item' => $ties->id]))
            ->assertSee('<option value="'.$ties->id.'" selected', false);
        $this->post(route('purchase-orders.store'), ['title' => 'Restock', 'supplier_id' => $this->supplier->id, 'lines' => [
            ['description' => 'Cable ties', 'stock_item_id' => $ties->id, 'quantity' => 20, 'unit_price' => '3.50'],
            ['description' => 'Delivery', 'quantity' => 1, 'unit_price' => '10'],
        ]])->assertSessionHasNoErrors();
        $order = PurchaseOrder::sole();
        [$tiesLine, $delivery] = $order->lines->all();
        $this->assertSame([$ties->id, null], [$tiesLine->stock_item_id, $delivery->stock_item_id]);

        $this->post(route('purchase-orders.receive', $order), ['received' => [$tiesLine->id => 5]])->assertForbidden();
        $order->update(['status' => 'approved']);

        $this->post(route('purchase-orders.receive', $order), ['received' => [$tiesLine->id => 5]])->assertSessionHasErrors(['warehouse_id' => 'Choose the warehouse the stock goes into.']);
        $this->post(route('purchase-orders.receive', $order), ['received' => [$tiesLine->id => 21], 'warehouse_id' => $main->id])->assertSessionHasErrors(["received.{$tiesLine->id}" => 'Only 20 still to come.']);
        $this->post(route('purchase-orders.receive', $order), ['received' => [$tiesLine->id => 5, $delivery->id => 1], 'warehouse_id' => $main->id])
            ->assertSessionHas('status', 'Booked in 6. The rest is still to come.');

        $this->assertSame([5, 'approved'], [$ties->onHand(), $order->fresh()->status]);
        $this->get(route('purchase-orders.show', $order))->assertSee('booked in 5 × Cable ties, 1 × Delivery into Main store')->assertSee('Book in what arrived');
        $this->get(route('stock.show', $ties))->assertSee("Purchase order #{$order->id}: Restock")->assertSee(route('purchase-orders.show', $order));

        $this->post(route('purchase-orders.receive', $order), ['received' => [$tiesLine->id => 15], 'warehouse_id' => $main->id])
            ->assertSessionHas('status', 'Booked in 15. Everything has arrived, so the order is received.');
        $this->assertSame([20, 'received'], [$ties->onHand(), $order->fresh()->status]);
        $this->get(route('purchase-orders.show', $order))->assertDontSee('Book in what arrived');
    }

    public function test_a_stock_order_is_only_received_by_booking_its_stock_in(): void
    {
        $ties = StockItem::factory()->create(['name' => 'Cable ties']);
        $main = Warehouse::factory()->create();
        $order = PurchaseOrder::factory()->create(['supplier_id' => $this->supplier->id, 'requested_by_id' => $this->requester->id, 'status' => 'approved']);
        $order->replaceLines([['description' => 'Cable ties', 'stock_item_id' => $ties->id, 'quantity' => 20, 'unit_price_cents' => 350]]);
        $shipment = Shipment::factory()->create(['direction' => 'inbound', 'purchase_order_id' => $order->id, 'supplier_id' => $this->supplier->id]);

        $shipment->markArrived($this->requester);
        $this->assertSame('approved', $order->fresh()->status);
        $this->actingAs($this->requester)->get(route('purchase-orders.show', $order))->assertSee("noted shipment #{$shipment->id} arrived; book the stock in")->assertSee('Book in what arrived');
        $this->post(route('purchase-orders.move', [$order, 'receive']))->assertSessionHasErrors('note');

        $this->post(route('purchase-orders.receive', $order), ['received' => [$order->lines()->value('id') => 20], 'warehouse_id' => $main->id]);
        $this->assertSame([20, 'received'], [$ties->onHand(), $order->fresh()->status]);
    }

    public function test_an_order_someone_else_has_just_decided_is_not_decided_again(): void
    {
        $order = PurchaseOrder::factory()->submitted()->create(['requested_by_id' => $this->requester->id, 'supplier_id' => $this->supplier->id]);
        $this->meanwhileOnceLoaded(PurchaseOrder::class, fn (PurchaseOrder $loaded) => PurchaseOrder::whereKey($loaded->id)->update(['status' => 'rejected']));

        $this->actingAs($this->approver)->post(route('purchase-orders.move', [$order, 'approve']))->assertStatus(409);

        $this->assertSame(['rejected', null], [$order->fresh()->status, $order->fresh()->decided_by_id]);
        $this->assertSame(0, $order->notes()->where('change', 'approved it')->count());
        Mail::assertNothingSent();
    }
}
