<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\DeletedRecord;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecycleBinTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_record_comes_back_with_what_was_deleted_and_unlinked_with_it(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.delete')->create();
        $admin = User::factory()->withPermissions('recycle_bin.manage')->create();
        $supplier = Supplier::factory()->blocked()->create(['name' => 'Cheapo Electrical']);
        $certificate = SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'insurance', 'reference' => 'PL-77', 'expires_on' => '2027-06-30']);
        $shipment = Shipment::factory()->create(['supplier_id' => $supplier->id]);

        $this->actingAs($buyer)->delete(route('suppliers.destroy', $supplier))->assertRedirect(route('suppliers.index'));
        $this->assertModelMissing($certificate);
        $this->assertNull($shipment->fresh()->supplier_id);

        $this->get(route('recycle-bin.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('recycle-bin.index'))->assertOk()->assertSee('Cheapo Electrical')->assertSee($buyer->name);

        $deleted = DeletedRecord::sole();
        $this->post(route('recycle-bin.restore', $deleted))->assertSessionHas('status', 'Supplier “Cheapo Electrical” is back.');

        $this->assertSame('Cheapo Electrical', Supplier::findOrFail($supplier->id)->name);
        $this->assertSame('PL-77', SupplierCertificate::findOrFail($certificate->id)->reference);
        $this->assertSame($supplier->id, $shipment->fresh()->supplier_id);
        $this->assertModelMissing($deleted);
    }

    public function test_it_wont_overwrite_a_record_and_doesnt_keep_secrets(): void
    {
        $admin = User::factory()->withPermissions('recycle_bin.manage')->create();
        $supplier = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $supplier->delete();
        Supplier::factory()->create(['id' => $supplier->id]);

        $this->actingAs($admin)->post(route('recycle-bin.restore', DeletedRecord::sole()))->assertSessionHasErrors('restore');

        ['token' => $token] = ApiToken::issue($admin, 'Script', 30);
        $token->delete();
        $this->assertSame(1, DeletedRecord::count());

        $this->delete(route('recycle-bin.destroy', DeletedRecord::sole()))->assertSessionHas('status', 'Deleted for good.');
        $this->assertSame(0, DeletedRecord::count());
    }
}
