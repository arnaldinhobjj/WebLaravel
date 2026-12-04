<?php

namespace Tests\Feature;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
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

    public function test_everyone_may_look_suppliers_up_but_not_change_them(): void
    {
        $supplier = Supplier::factory()->create(['name' => 'Brightline IT']);

        $this->actingAs(User::factory()->create())->get(route('suppliers.index'))->assertOk()->assertSee('Brightline IT');
        $this->get(route('suppliers.create'))->assertForbidden();
        $this->put(route('suppliers.update', $supplier), ['name' => 'Renamed', 'category' => 'it', 'status' => 'approved'])->assertForbidden();
    }
}
