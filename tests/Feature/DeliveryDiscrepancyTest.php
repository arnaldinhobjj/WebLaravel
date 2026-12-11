<?php

namespace Tests\Feature;

use App\Models\DeliveryDiscrepancy;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryDiscrepancyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_short_delivery_is_recorded_raised_and_credited(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $buyer = User::factory()->create(['name' => 'Priya Natarajan']);
        $nordic = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $order = PurchaseOrder::factory()->create(['title' => 'Anchor bolts', 'supplier_id' => $nordic->id, 'requested_by_id' => $buyer->id, 'status' => 'approved']);
        $stores = User::factory()->withPermissions('discrepancies.view', 'discrepancies.create', 'discrepancies.edit')->create();

        $this->actingAs($stores)->post(route('discrepancies.store'), ['received_on' => '2026-12-09', 'kind' => 'short', 'item' => 'M10 anchor bolts', 'status' => 'open'])
            ->assertSessionHasErrors(['supplier_id' => 'Pick the supplier, or the purchase order it was for.']);
        $this->post(route('discrepancies.store'), [
            'purchase_order_id' => $order->id, 'received_on' => '2026-12-09', 'kind' => 'short', 'item' => 'M10 anchor bolts',
            'quantity_expected' => 10, 'quantity_received' => 8, 'value' => '45.50', 'status' => 'open',
        ])->assertSessionHas('status', 'Recorded: M10 anchor bolts.');
        $discrepancy = DeliveryDiscrepancy::sole();
        $this->assertSame([$nordic->id, 4550, null], [$discrepancy->supplier_id, $discrepancy->value_cents, $discrepancy->raised_on]);
        $this->assertSame(['Delivery problem on Anchor bolts — Short delivered: M10 anchor bolts (10 expected, 8 received).'], $buyer->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        $fields = ['purchase_order_id' => $order->id, 'received_on' => '2026-12-09', 'kind' => 'short', 'item' => 'M10 anchor bolts', 'value' => '45.50'];
        $this->put(route('discrepancies.update', $discrepancy), [...$fields, 'status' => 'raised', 'supplier_reference' => 'NF-CASE-118'])->assertSessionHas('status', 'Saved.');
        $this->assertSame('2026-12-10', $discrepancy->refresh()->raised_on->toDateString());

        $this->travelTo('2026-12-18 10:00:00');
        $this->get(route('discrepancies.index'))->assertOk()->assertSeeInOrder(['Open', '1 · £45.50', 'With the supplier over 7 days', '1', 'M10 anchor bolts', 'raised 10 Dec']);

        $this->put(route('discrepancies.update', $discrepancy), [...$fields, 'status' => 'resolved'])->assertSessionHasErrors(['outcome' => 'Say how it was put right.']);
        $this->put(route('discrepancies.update', $discrepancy), [...$fields, 'status' => 'resolved', 'outcome' => 'credit'])->assertSessionHasErrors(['credit' => 'Say how much the credit note is for.']);
        $this->put(route('discrepancies.update', $discrepancy), [...$fields, 'status' => 'resolved', 'outcome' => 'credit', 'credit' => '45.50']);
        $this->assertSame(['2026-12-10', '2026-12-18', 4550], [$discrepancy->refresh()->raised_on->toDateString(), $discrepancy->resolved_on->toDateString(), $discrepancy->credit_cents]);
        $this->get(route('discrepancies.index', ['tab' => 'closed']))->assertSeeInOrder(['Credited this year', '£45.50', 'Resolved', 'Credit note · £45.50']);
    }

    public function test_recording_and_settling_need_their_own_permissions(): void
    {
        $discrepancy = DeliveryDiscrepancy::create(['supplier_id' => Supplier::factory()->create()->id, 'received_on' => '2026-12-01', 'kind' => 'damaged', 'item' => 'Pallet wrap', 'status' => 'open']);
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->create())->get(route('discrepancies.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('discrepancies.view', 'discrepancies.create')->create())
            ->get(route('discrepancies.index'))->assertOk()->assertSee('Pallet wrap')->assertSee('Record a discrepancy')->assertDontSee(route('discrepancies.edit', $discrepancy));
        $this->get(route('discrepancies.edit', $discrepancy))->assertForbidden();
    }
}
