<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShipmentTest extends TestCase
{
    use RefreshDatabase;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->clerk = User::factory()->withPermissions('shipments.view', 'shipments.create', 'shipments.edit', 'purchase_orders.view')->create(['name' => 'Helena Brandt']);
    }

    public function test_receiving_a_delivery_for_an_approved_order_receives_the_order(): void
    {
        $order = PurchaseOrder::factory()->submitted()->create(['title' => 'Anchor bolts']);
        $order->move('approve', User::factory()->create());

        $this->actingAs($this->clerk)->get(route('shipments.create', ['purchase_order' => $order->id]))->assertSee("PO #{$order->id} Anchor bolts");
        $this->post(route('shipments.store'), [
            'direction' => 'inbound', 'title' => 'Bolts', 'purchase_order_id' => $order->id, 'carrier' => 'dhl', 'tracking_number' => '49 27', 'expected_on' => '2026-12-04',
        ])->assertSessionHasNoErrors();

        $shipment = Shipment::sole();
        $this->assertSame("Shipment #{$shipment->id} logged.", session('status'));
        $this->assertSame([$order->supplier_id, 'booked'], [$shipment->supplier_id, $shipment->status]);
        $this->get(route('shipments.index'))->assertSee('Bolts')->assertSee('tracking-id=49%2027', false);

        $this->patch(route('shipments.status', $shipment), ['status' => 'arrived'])
            ->assertSessionHas('status', "Shipment #{$shipment->id} received. Purchase order #{$order->id} is marked received.");
        $this->assertSame(['arrived', $this->clerk->id], [$shipment->fresh()->status, $shipment->fresh()->handled_by_id]);
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame("Arrived with shipment #{$shipment->id}.", $order->notes()->reorder()->latest('id')->value('body'));

        $this->patch(route('shipments.status', $shipment), ['status' => 'cancelled'])->assertForbidden();
    }

    public function test_the_tabs_and_who_may_log_them(): void
    {
        Shipment::factory()->create(['title' => 'Due today']);
        Shipment::factory()->create(['title' => 'Two days late', 'expected_on' => '2026-12-02']);
        Shipment::factory()->outbound()->create(['title' => 'Going out next week', 'expected_on' => '2026-12-10']);
        Shipment::factory()->create(['title' => 'Came this morning', 'status' => 'arrived', 'arrived_at' => '2026-12-04 08:00:00', 'expected_on' => '2026-12-03']);
        Shipment::factory()->create(['title' => 'Came last week', 'status' => 'arrived', 'arrived_at' => '2026-11-27 08:00:00', 'supplier_id' => Supplier::factory()->create(['name' => 'Nordic Fixings'])]);

        $this->actingAs($this->clerk)->get(route('shipments.index'))
            ->assertSee('1 late.')->assertSee('Due today')->assertSee('Came this morning')->assertDontSee('Two days late')->assertDontSee('Going out next week');
        $this->get(route('shipments.index', ['tab' => 'late']))->assertSee('Two days late')->assertDontSee('Due today');
        $this->get(route('shipments.index', ['tab' => 'expected', 'direction' => 'outbound']))->assertSee('Going out next week')->assertDontSee('Due today');
        $this->get(route('shipments.index', ['tab' => 'done', 'q' => 'nordic']))->assertSee('Came last week')->assertDontSee('Came this morning');

        $everyone = User::factory()->create();
        $this->actingAs($everyone)->get(route('shipments.index'))->assertOk()->assertDontSee('Received</button>', false);
        $this->get(route('calendar.index', ['month' => '2026-12']))->assertSee('In: Two days late')->assertSee('Out: Going out next week');
        $this->post(route('shipments.store'), ['direction' => 'inbound', 'title' => 'Mine'])->assertForbidden();
    }
}
