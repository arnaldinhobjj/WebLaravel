<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_certificates_are_added_renewed_and_flagged_when_they_run_out(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.edit')->create();
        $supplier = Supplier::factory()->create(['name' => 'Acme Filters']);

        $this->actingAs($buyer)->post(route('suppliers.certificates.store', $supplier), ['type' => 'public_liability', 'reference' => 'PL-881', 'expires_on' => '2026-12-01'])
            ->assertSessionHas('status', 'Added Public liability insurance.');
        $this->post(route('suppliers.certificates.store', $supplier), ['type' => 'iso_9001', 'expires_on' => '2026-12-20']);
        $this->post(route('suppliers.certificates.store', $supplier), ['type' => 'nonsense', 'expires_on' => '2026-12-20'])->assertSessionHasErrors('type');

        $this->get(route('suppliers.index'))->assertSee('1 certificate expired');
        $this->get(route('suppliers.show', $supplier))->assertSee('Expired 1 Dec 2026')->assertSee('Runs out 20 Dec 2026')->assertSee('PL-881');

        $this->post(route('suppliers.certificates.store', $supplier), ['type' => 'public_liability', 'reference' => 'PL-990', 'expires_on' => '2027-12-01'])
            ->assertSessionHas('status', 'Renewed Public liability insurance.');
        $this->assertSame(2, $supplier->certificates()->count());
        $this->get(route('suppliers.index'))->assertDontSee('expired')->assertSee('1 certificate running out');

        $other = Supplier::factory()->create();
        $iso = SupplierCertificate::where('type', 'iso_9001')->sole();
        $this->delete(route('suppliers.certificates.destroy', [$other, $iso]))->assertNotFound();
        $this->delete(route('suppliers.certificates.destroy', [$supplier, $iso]))->assertSessionHas('status', 'Removed ISO 9001 (quality).');

        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('suppliers.view')->create();
        $this->actingAs($viewer)->post(route('suppliers.certificates.store', $supplier), ['type' => 'iso_9001', 'expires_on' => '2027-01-01'])->assertForbidden();
    }
}
