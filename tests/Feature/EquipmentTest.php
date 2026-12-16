<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\MaintenanceTask;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EquipmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_is_registered_and_listed_by_tab(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $manager = User::factory()->withPermissions('equipment.view', 'equipment.create', 'equipment.edit', 'equipment.delete')->create();

        $this->actingAs($manager)->post(route('equipment.store'), [
            'asset_tag' => ' fv-0107 ', 'name' => 'Cordless drill', 'category' => 'tools', 'status' => 'in_use',
            'assigned_to_id' => $manager->id, 'purchased_on' => '2026-01-01', 'purchase_cost' => '189.99', 'warranty_ends_on' => '2027-01-01',
        ])->assertSessionHasNoErrors();
        $drill = Equipment::sole();
        $this->assertSame(['FV-0107', 18999], [$drill->asset_tag, $drill->purchase_cost_cents]);

        $this->post(route('equipment.store'), ['asset_tag' => 'FV-0107', 'name' => 'Again', 'category' => 'tools', 'status' => 'in_use'])
            ->assertSessionHasErrors(['asset_tag' => 'Another piece of equipment has this asset tag.']);
        $this->post(route('equipment.store'), ['asset_tag' => 'FV-1', 'name' => 'Drill', 'category' => 'tools', 'status' => 'in_use', 'purchased_on' => '2026-05-01', 'warranty_ends_on' => '2026-04-01'])
            ->assertSessionHasErrors('warranty_ends_on');

        Equipment::factory()->create(['asset_tag' => 'FV-0201', 'name' => 'Pallet truck', 'status' => 'in_repair']);
        Equipment::factory()->create(['asset_tag' => 'FV-0202', 'name' => 'Floor scrubber', 'status' => 'retired']);

        $this->get(route('equipment.index'))->assertSee('Cordless drill')->assertSee('Pallet truck')->assertDontSee('Floor scrubber');
        $this->get(route('equipment.index', ['tab' => 'mine']))->assertSee('Cordless drill')->assertDontSee('Pallet truck');
        $this->get(route('equipment.index', ['tab' => 'warranty']))->assertSee('Cordless drill')->assertDontSee('Pallet truck');
        $this->get(route('equipment.index', ['tab' => 'in_repair']))->assertSee('Pallet truck')->assertDontSee('Cordless drill');
        $this->get(route('equipment.index', ['tab' => 'retired']))->assertSee('Floor scrubber');
        $this->get(route('equipment.show', $drill))->assertSee('The warranty runs out on 1 Jan 2027.');

        $this->delete(route('equipment.destroy', $drill))->assertRedirect(route('equipment.index'));
        $this->assertModelMissing($drill);
    }

    public function test_faults_and_maintenance_are_raised_from_the_equipment(): void
    {
        $planner = User::factory()->withPermissions('equipment.view', 'equipment.delete', 'work_orders.view', 'work_orders.create', 'maintenance.view', 'maintenance.create')->create();
        $truck = Equipment::factory()->create(['asset_tag' => 'FV-0033', 'name' => 'Pallet truck', 'location' => 'Dock 2']);

        $this->actingAs($planner)->get(route('work-orders.create', ['equipment' => $truck->id]))
            ->assertSee('value="Repair: Pallet truck"', false)->assertSee('name="equipment_id" value="'.$truck->id.'"', false);
        $this->post(route('work-orders.store'), ['title' => 'Repair: Pallet truck', 'priority' => 'high', 'equipment_id' => $truck->id])->assertSessionHasNoErrors();
        $order = WorkOrder::sole();
        $this->assertSame($truck->id, $order->equipment_id);
        $this->get(route('work-orders.show', $order))->assertSee('FV-0033 Pallet truck');

        $this->get(route('maintenance.create', ['equipment' => $truck->id]))->assertSee('value="Service Pallet truck"', false);
        $this->post(route('maintenance.store'), ['name' => 'Service the pallet truck', 'every_days' => 90, 'next_due_on' => today()->addMonth()->toDateString(), 'equipment_id' => $truck->id])->assertSessionHasNoErrors();
        $this->assertSame($truck->id, MaintenanceTask::sole()->equipment_id);

        $this->get(route('equipment.show', $truck))->assertSee('Repair: Pallet truck')->assertSee('Service the pallet truck');
        $this->delete(route('equipment.destroy', $truck))->assertSessionHas('status', 'FV-0033 Pallet truck has work orders, so it stays on record. Retire it instead.');
        $this->assertModelExists($truck);
    }
}
