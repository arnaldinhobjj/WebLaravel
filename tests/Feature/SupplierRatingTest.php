<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierRatingTest extends TestCase
{
    use RefreshDatabase;

    public function test_received_orders_are_rated_once_and_averaged_into_a_scorecard(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $other = Supplier::factory()->create(['name' => 'Cheapo Electrical']);
        $received = PurchaseOrder::factory()->create(['supplier_id' => $supplier->id, 'status' => 'received', 'title' => 'Cable ties']);
        $open = PurchaseOrder::factory()->submitted()->create(['supplier_id' => $supplier->id]);
        $elsewhere = PurchaseOrder::factory()->create(['supplier_id' => $other->id, 'status' => 'received']);
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.rate', 'purchase_orders.view')->create(['name' => 'Priya Natarajan']);

        $this->actingAs($buyer)->get(route('purchase-orders.show', $received))->assertSee('Rate Nordic Fixings');
        $this->get(route('suppliers.show', $supplier))->assertSee('Nobody has rated Nordic Fixings yet.')->assertSee("#{$received->id} Cable ties");

        foreach ([$open, $elsewhere] as $notRateable) {
            $this->post(route('suppliers.rate', $supplier), ['purchase_order_id' => $notRateable->id, 'quality' => 5, 'delivery' => 5, 'price' => 5])
                ->assertSessionHasErrors('purchase_order_id');
        }
        $this->post(route('suppliers.rate', $supplier), ['quality' => 6, 'delivery' => 0, 'price' => 3])->assertSessionHasErrors(['quality', 'delivery']);

        $this->post(route('suppliers.rate', $supplier), ['purchase_order_id' => $received->id, 'quality' => 5, 'delivery' => 2, 'price' => 4, 'comment' => 'Two days late'])
            ->assertSessionHas('status', 'Rated Nordic Fixings 3.7 out of 5.');
        $this->post(route('suppliers.rate', $supplier), ['purchase_order_id' => $received->id, 'quality' => 1, 'delivery' => 1, 'price' => 1])->assertSessionHasErrors('purchase_order_id');
        $this->post(route('suppliers.rate', $supplier), ['quality' => 4, 'delivery' => 4, 'price' => 3])->assertSessionHasNoErrors();

        $this->assertSame(['quality' => 4.5, 'delivery' => 3.0, 'price' => 3.5, 'overall' => 3.7, 'count' => 2], $supplier->scorecard());
        $this->assertNull($other->scorecard());
        $this->get(route('suppliers.index'))->assertSee('3.7 / 5')->assertSee('Not rated');
        $this->get(route('suppliers.show', $supplier))->assertSee('Two days late')->assertDontSee("#{$received->id} Cable ties</option>", false);
        $this->get(route('purchase-orders.show', $received))->assertDontSee('Rate Nordic Fixings');

        $rating = $supplier->ratings()->latest('id')->first();
        $viewer = User::factory()->withPermissions('suppliers.view', 'suppliers.rate')->create();
        $this->actingAs($viewer)->delete(route('suppliers.ratings.destroy', [$supplier, $rating]))->assertForbidden();
        $this->delete(route('suppliers.ratings.destroy', [$other, $rating]))->assertNotFound();
        $this->actingAs($buyer)->delete(route('suppliers.ratings.destroy', [$supplier, $rating]))->assertSessionHas('status', 'Rating removed.');
        $this->assertSame(1, $supplier->ratings()->count());
    }
}
