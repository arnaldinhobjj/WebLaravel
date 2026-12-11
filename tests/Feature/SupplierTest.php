<?php

namespace Tests\Feature;

use App\Models\DeliveryDiscrepancy;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    public function test_suppliers_are_searched_filtered_and_kept_while_they_have_orders(): void
    {
        $manager = User::factory()->withPermissions('suppliers.view', 'suppliers.create', 'suppliers.edit', 'suppliers.delete')->create();
        $this->actingAs($manager)->post(route('suppliers.store'), [
            'name' => 'Nordic Fixings', 'category' => 'parts', 'status' => 'approved', 'account_number' => 'FV-1182', 'email' => 'orders@nordic.test',
        ])->assertSessionHas('status', 'Added Nordic Fixings.');
        $this->post(route('suppliers.store'), ['name' => 'Nordic Fixings', 'category' => 'parts', 'status' => 'approved'])->assertSessionHasErrors('name');
        $nordic = Supplier::sole();
        $blocked = Supplier::factory()->blocked()->create(['name' => 'Cheapo Electrical', 'category' => 'it']);

        $this->get(route('suppliers.index', ['q' => 'fv-11']))->assertSee('Nordic Fixings')->assertDontSee('Cheapo Electrical');
        $this->get(route('suppliers.index', ['category' => 'it']))->assertSee('Cheapo Electrical')->assertDontSee('Nordic Fixings');
        $this->get(route('suppliers.show', $blocked))->assertSee('new purchase orders can’t go to it');

        PurchaseOrder::factory()->create(['supplier_id' => $nordic->id]);
        $this->from(route('suppliers.show', $nordic))->delete(route('suppliers.destroy', $nordic))
            ->assertSessionHas('status', 'Nordic Fixings has 1 purchase order, so it stays on record. Block it instead.');
        $this->assertModelExists($nordic);

        $this->delete(route('suppliers.destroy', $blocked))->assertRedirect(route('suppliers.index'));
        $this->assertModelMissing($blocked);
    }

    public function test_the_supplier_page_lists_its_delivery_problems_and_returns_open_ones_first(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => ['suppliers.view']]);
        $nordic = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $other = Supplier::factory()->create(['name' => 'Kestrel Tools']);
        $problem = ['kind' => 'short', 'quantity_expected' => 6, 'quantity_received' => 4];
        DeliveryDiscrepancy::create([...$problem, 'supplier_id' => $nordic->id, 'received_on' => '2026-09-01', 'item' => 'Wall plugs', 'status' => 'open']);
        foreach (range(1, 10) as $day) {
            DeliveryDiscrepancy::create([...$problem, 'supplier_id' => $nordic->id, 'received_on' => "2026-11-{$day}", 'item' => "Settled item {$day}", 'status' => 'resolved', 'outcome' => 'credit']);
        }
        DeliveryDiscrepancy::create([...$problem, 'supplier_id' => $other->id, 'received_on' => '2026-12-01', 'item' => 'Kestrel saw', 'status' => 'open']);
        $return = SupplierReturn::create(['supplier_id' => $nordic->id, 'reason' => 'faulty', 'status' => 'authorised', 'rma_reference' => 'RMA-9', 'authorised_on' => '2026-12-01']);
        $return->lines()->create(['description' => 'Drill bits', 'quantity' => 6]);
        $kestrelReturn = SupplierReturn::create(['supplier_id' => $other->id, 'reason' => 'faulty', 'status' => 'requested']);

        $buyer = User::factory()->withPermissions('discrepancies.view', 'supplier_returns.view')->create();
        $this->actingAs($buyer)->get(route('suppliers.show', $nordic))->assertOk()
            ->assertSeeInOrder(['Delivery problems', '1 open', 'Wall plugs', 'Not raised yet', 'Settled item 10', 'Settled item 2'])
            ->assertDontSee('Settled item 1<', false)->assertDontSee('Kestrel saw')
            ->assertSeeInOrder(['Returns', '1 open', $return->number(), '6 × Drill bits', 'Authorised, to send', 'late'])
            ->assertDontSee($kestrelReturn->number());
        $this->get(route('supplier-returns.index', ['tab' => 'all', 'supplier' => $nordic->id]))->assertOk()
            ->assertSee('Returns to Nordic Fixings only.')->assertSee($return->number())->assertDontSee($kestrelReturn->number())
            ->assertSeeInOrder(['Waiting for authorisation', '<strong>0</strong>', 'To send', '<strong>1</strong>'], false);
        $this->get(route('supplier-returns.index'))->assertSeeInOrder(['Waiting for authorisation', '<strong>1</strong>', 'To send', '<strong>1</strong>'], false);
        $this->actingAs(User::factory()->withPermissions('discrepancies.view')->create())->get(route('discrepancies.index', ['supplier' => $nordic->id]))
            ->assertSeeInOrder(['<span class="muted">Open</span>', '<strong>1</strong>'], false);
        $this->get(route('discrepancies.index'))->assertSeeInOrder(['<span class="muted">Open</span>', '<strong>2</strong>'], false);
        $this->actingAs($buyer);

        $this->actingAs(User::factory()->create())->get(route('suppliers.show', $nordic))->assertOk()
            ->assertDontSee('Delivery problems')->assertDontSee('Wall plugs')->assertDontSee($return->number());

        // Without the supplier pages the filter is ignored.
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($buyer->fresh())->get(route('supplier-returns.index', ['tab' => 'all', 'supplier' => $nordic->id]))->assertOk()
            ->assertDontSee('Returns to Nordic Fixings only.')->assertSee($return->number())->assertSee($kestrelReturn->number());
    }

    public function test_everyone_may_look_suppliers_up_but_not_change_them(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Brightline IT']);

        $this->actingAs(User::factory()->create())->get(route('suppliers.index'))->assertOk()->assertSee('Brightline IT');
        $this->get(route('suppliers.create'))->assertForbidden();
        $this->put(route('suppliers.update', $supplier), ['name' => 'Renamed', 'category' => 'it', 'status' => 'approved'])->assertForbidden();
    }
}
