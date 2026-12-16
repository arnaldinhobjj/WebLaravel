<?php

namespace Tests\Feature;

use App\Models\CustomField;
use App\Models\Equipment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admins_add_fields_that_records_then_fill_in(): void
    {
        $admin = User::factory()->withPermissions('custom_fields.manage')->create();
        $this->actingAs(User::factory()->create())->get(route('custom-fields.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('custom-fields.store'), ['area' => 'equipment', 'label' => 'Warranty provider', 'type' => 'choice', 'is_required' => '1'])
            ->assertSessionHasErrors(['options' => 'List the choices, one per line.']);
        $this->post(route('custom-fields.store'), ['area' => 'equipment', 'label' => 'Warranty provider', 'type' => 'choice', 'options' => "Makita\nBosch\n", 'is_required' => '1'])
            ->assertSessionHas('status', 'Added “Warranty provider” to Equipment.');
        $this->post(route('custom-fields.store'), ['area' => 'equipment', 'label' => 'Has a case', 'type' => 'yes_no']);
        [$provider, $case] = CustomField::orderBy('id')->get()->all();
        $this->assertSame(['Makita', 'Bosch'], $provider->choices());

        $manager = User::factory()->withPermissions('equipment.view', 'equipment.create', 'equipment.edit')->create();
        $drill = ['asset_tag' => 'FV-0107', 'name' => 'Cordless drill', 'category' => 'tools', 'status' => 'in_use'];
        $this->actingAs($manager)->get(route('equipment.create'))->assertOk()->assertSee('More details')->assertSee('Warranty provider');
        $this->post(route('equipment.store'), [...$drill, 'custom' => [$provider->id => 'Dewalt']])
            ->assertSessionHasErrors(["custom.{$provider->id}" => 'The selected Warranty provider is invalid.']);
        $this->post(route('equipment.store'), [...$drill, 'custom' => [$provider->id => 'Bosch', $case->id => '1']])->assertSessionHasNoErrors();

        $equipment = Equipment::sole();
        $this->get(route('equipment.show', $equipment))->assertSee('Warranty provider')->assertSee('Bosch')->assertSee('Has a case');

        $this->put(route('equipment.update', $equipment), [...$drill, 'custom' => [$provider->id => 'Makita', $case->id => '0']])->assertSessionHasNoErrors();
        $this->get(route('equipment.edit', $equipment))->assertSee('<option value="Makita" selected>', false);

        $this->actingAs($admin)->delete(route('custom-fields.destroy', $provider));
        $this->assertSame(1, CustomField::count());
        $this->assertDatabaseMissing('custom_field_values', ['custom_field_id' => $provider->id]);
    }

    public function test_fields_stay_with_their_own_kind_of_record(): void
    {
        $admin = User::factory()->withPermissions('custom_fields.manage', 'suppliers.view', 'suppliers.create', 'equipment.view', 'equipment.create')->create();
        $this->actingAs($admin)->post(route('custom-fields.store'), ['area' => 'suppliers', 'label' => 'VAT number', 'type' => 'text']);
        $this->post(route('custom-fields.store'), ['area' => 'nowhere', 'label' => 'X', 'type' => 'text'])->assertSessionHasErrors('area');

        $this->get(route('suppliers.create'))->assertSee('VAT number');
        $this->post(route('suppliers.store'), ['name' => 'Nordic Fixings', 'category' => 'parts', 'status' => 'approved', 'custom' => [CustomField::sole()->id => 'GB123']])->assertSessionHasNoErrors();
        $this->get(route('suppliers.show', Supplier::sole()))->assertSee('GB123');
        $this->get(route('equipment.create'))->assertOk()->assertDontSee('VAT number');
    }
}
