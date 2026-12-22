<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Contract;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Equipment;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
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

        $this->assertFalse($case->show_in_list);
        $this->actingAs($admin)->put(route('custom-fields.update', $case), ['label' => 'Has a case', 'show_in_list' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($case->fresh()->show_in_list);

        $this->delete(route('custom-fields.destroy', $provider));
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

    public function test_lists_show_chosen_fields_and_search_looks_in_all_of_them(): void
    {
        $shown = CustomField::create(['area' => 'equipment', 'label' => 'Warranty provider', 'type' => 'text', 'show_in_list' => true]);
        $hidden = CustomField::create(['area' => 'equipment', 'label' => 'Fuel card', 'type' => 'text']);
        $hasCase = CustomField::create(['area' => 'equipment', 'label' => 'Has a case', 'type' => 'yes_no']);
        $drill = Equipment::factory()->create(['name' => 'Cordless drill']);
        $saw = Equipment::factory()->create(['name' => 'Mitre saw', 'asset_tag' => 'FV-0000', 'serial' => null]);
        CustomFieldValue::create(['custom_field_id' => $shown->id, 'record_id' => $drill->id, 'value' => 'Bosch']);
        CustomFieldValue::create(['custom_field_id' => $hidden->id, 'record_id' => $drill->id, 'value' => 'FC-7781']);
        CustomFieldValue::create(['custom_field_id' => $hasCase->id, 'record_id' => $saw->id, 'value' => '1']);

        $this->actingAs(User::factory()->withPermissions('equipment.view')->create());
        $this->get(route('equipment.index'))->assertOk()->assertSee('<th>Warranty provider</th>', false)->assertSee('>Bosch</td>', false)->assertDontSee('Fuel card');
        $this->get(route('equipment.index', ['q' => 'fc-77']))->assertSee('Cordless drill')->assertDontSee('Mitre saw');
        $this->get(route('equipment.index', ['q' => '1']))->assertDontSee('Mitre saw');

        $inspected = CustomField::create(['area' => 'equipment', 'label' => 'Inspected', 'type' => 'date', 'show_in_list' => true]);
        CustomFieldValue::create(['custom_field_id' => $inspected->id, 'record_id' => $drill->id, 'value' => '2026-03-04']);
        foreach (['4 mar 2026', '04 Mar 2026', '4 March 2026', '04/03/2026', '4/3/2026', 'mar 2026', '2026-03'] as $typed) {
            $this->get(route('equipment.index', ['q' => $typed]))->assertSee('Cordless drill')->assertDontSee('Mitre saw');
        }
        foreach (['5 mar 2026', '32 feb 2026', 'iso 9001', 'mar 20261', '04/03/20261', '4/13/2026', 'march'] as $typed) {
            $this->get(route('equipment.index', ['q' => $typed]))->assertOk()->assertDontSee('Cordless drill');
        }

        CustomFieldValue::where('custom_field_id', $shown->id)->update(['value' => str_repeat('x', 500)]);
        $this->get(route('equipment.index'))->assertSee(str_repeat('x', 80).'...')->assertDontSee(str_repeat('x', 81));

        $hidden->update(['area' => 'suppliers']);
        $this->get(route('equipment.index', ['q' => 'fc-77']))->assertDontSee('Cordless drill');
    }

    public function test_every_area_list_shows_and_searches_its_fields(): void
    {
        $records = [
            'suppliers' => [Supplier::factory()->create(), 'suppliers.index', 'suppliers.view', []],
            'vehicles' => [Vehicle::factory()->create(), 'fleet.index', 'fleet.view', []],
            'buildings' => [Building::factory()->create(), 'buildings.index', 'buildings.view', []],
            'contracts' => [Contract::factory()->create(), 'contracts.index', 'contracts.view', ['tab' => 'all']],
        ];

        foreach ($records as $area => [$record, $route, $permission, $tab]) {
            $field = CustomField::create(['area' => $area, 'label' => "Cost centre {$area}", 'type' => 'text', 'show_in_list' => true]);
            CustomFieldValue::create(['custom_field_id' => $field->id, 'record_id' => $record->id, 'value' => "CC-{$area}"]);

            $this->actingAs(User::factory()->withPermissions($permission)->create());
            $this->get(route($route, $tab))->assertOk()->assertSee("Cost centre {$area}")->assertSee("CC-{$area}");
            $this->get(route($route, [...$tab, 'q' => "cc-{$area}"]))->assertOk()->assertSee("CC-{$area}");
            $this->get(route($route, [...$tab, 'q' => 'nothing matches this']))->assertOk()->assertDontSee("CC-{$area}");
        }
    }

    public function test_exports_end_with_every_custom_field_for_people_who_may_see_them(): void
    {
        $provider = CustomField::create(['area' => 'equipment', 'label' => 'Warranty provider', 'type' => 'text']);
        $serviced = CustomField::create(['area' => 'equipment', 'label' => 'Last serviced', 'type' => 'date']);
        $coldest = CustomField::create(['area' => 'equipment', 'label' => '=1+1', 'type' => 'number']);
        $drill = Equipment::factory()->create(['asset_tag' => 'FV-0107', 'status' => 'in_use']);
        CustomFieldValue::create(['custom_field_id' => $provider->id, 'record_id' => $drill->id, 'value' => '=HYPERLINK("x")']);
        CustomFieldValue::create(['custom_field_id' => $serviced->id, 'record_id' => $drill->id, 'value' => '2026-03-04']);
        CustomFieldValue::create(['custom_field_id' => $coldest->id, 'record_id' => $drill->id, 'value' => '-18']);
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->withPermissions('equipment.view')->create());
        $csv = $this->get(route('reports.exports.register', 'equipment'))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Warranty ends","Warranty provider","Last serviced",\'=1+1', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""x"")",2026-03-04,-18', $csv);
        $this->get(route('reports.exports.register', ['register' => 'equipment', 'format' => 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get(route('reports.exports.register', 'suppliers'))->assertForbidden();

        $this->actingAs(User::factory()->withPermissions('reports.assets')->create());
        $this->assertStringNotContainsString('Warranty provider', $this->get(route('reports.assets.export'))->assertOk()->streamedContent());
        $this->actingAs(User::factory()->withPermissions('reports.assets', 'equipment.view')->create());
        $assets = $this->get(route('reports.assets.export'))->streamedContent();
        $this->assertStringContainsString('"Residual value","Warranty provider","Last serviced",\'=1+1', $assets);
        $this->assertStringContainsString(',2026-03-04,-18', $assets);
    }

    public function test_exported_numbers_are_exactly_what_was_typed(): void
    {
        $field = CustomField::create(['area' => 'equipment', 'label' => 'Reading', 'type' => 'number']);
        $typed = ['FV-1' => '007', 'FV-2' => '-123456789.123456', 'FV-3' => '0.00001'];
        foreach ($typed as $tag => $value) {
            CustomFieldValue::create(['custom_field_id' => $field->id, 'record_id' => Equipment::factory()->create(['asset_tag' => $tag])->id, 'value' => $value]);
        }

        $this->actingAs(User::factory()->withPermissions('equipment.view', 'reports.assets')->create());
        foreach ([route('reports.exports.register', 'equipment'), route('reports.assets.export')] as $url) {
            $csv = $this->get($url)->assertOk()->streamedContent();
            foreach ($typed as $tag => $value) {
                $this->assertMatchesRegularExpression('/^'.$tag.',.*,'.preg_quote($value, '/').'$/m', $csv);
            }
        }
    }

    public function test_the_fleet_export_says_which_vehicles_are_sold(): void
    {
        Vehicle::factory()->create(['registration' => 'AB12CDE', 'status' => 'sold']);

        $this->actingAs(User::factory()->withPermissions('fleet.view')->create());
        $csv = $this->get(route('reports.exports.register', 'vehicles'))->assertOk()->streamedContent();
        $this->assertMatchesRegularExpression('/^AB12CDE,.*,Sold,/m', $csv);
    }
}
