<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\Incident;
use App\Models\LiftingEquipment;
use App\Models\MaintenanceTask;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->manager = User::factory()->withPermissions('buildings.view', 'buildings.create', 'buildings.edit', 'buildings.delete', 'incidents.view_all')->create(['name' => 'Alex Morgan']);
    }

    public function test_a_building_can_be_added_edited_and_removed_keeping_its_tasks(): void
    {
        $this->actingAs($this->manager)->post(route('buildings.store'), [
            'name' => 'Building C', 'code' => 'BC', 'address' => '1 Gate Road', 'floors' => 3, 'contact_id' => $this->manager->id,
        ])->assertRedirect();

        $building = Building::sole();
        $this->assertSame(['Building C (BC)', 3], [$building->label(), $building->floors]);
        $this->post(route('buildings.store'), ['name' => 'Building C'])->assertSessionHasErrors('name');

        $this->put(route('buildings.update', $building), ['name' => 'Building C', 'floors' => 4, 'contact_id' => ''])->assertRedirect();
        $this->assertSame([4, null], [$building->fresh()->floors, $building->fresh()->contact_id]);

        $task = MaintenanceTask::factory()->create(['building_id' => $building->id]);
        $this->delete(route('buildings.destroy', $building))->assertRedirect(route('buildings.index'));
        $this->assertModelMissing($building);
        $this->assertNull($task->fresh()->building_id);
    }

    public function test_the_building_page_shows_its_maintenance_and_open_incidents(): void
    {
        $building = Building::factory()->create(['name' => 'Warehouse B']);
        MaintenanceTask::factory()->create(['name' => 'Inspect forklift chains', 'building_id' => $building->id, 'next_due_on' => '2026-12-01']);
        MaintenanceTask::factory()->create(['name' => 'Somewhere else']);
        Incident::factory()->create(['title' => 'Pallet slipped', 'building_id' => $building->id, 'status' => 'open']);
        Incident::factory()->create(['title' => 'Old closed one', 'building_id' => $building->id, 'status' => 'closed', 'outcome' => 'Fixed']);

        $this->actingAs($this->manager)->get(route('buildings.index'))->assertSee('Warehouse B')->assertSee('1 overdue')->assertSee('1 open incident');
        $this->get(route('buildings.show', $building))
            ->assertSee('Inspect forklift chains')->assertDontSee('Somewhere else')
            ->assertSee('Pallet slipped')->assertDontSee('Old closed one');
    }

    public function test_maintenance_tasks_and_incidents_can_name_their_building(): void
    {
        $building = Building::factory()->create(['name' => 'Power house']);
        $planner = User::factory()->withPermissions('maintenance.create')->create();

        $this->actingAs($planner)->post(route('maintenance.store'), ['name' => 'Service generator', 'every_days' => 30, 'next_due_on' => '2026-12-10', 'building_id' => $building->id])->assertRedirect();
        $this->assertSame($building->id, MaintenanceTask::sole()->building_id);

        $this->post(route('incidents.store'), [
            'title' => 'Oil leak', 'type' => 'environmental', 'severity' => 'low', 'occurred_at' => '2026-12-04 09:00', 'description' => 'Small leak under the generator.', 'building_id' => $building->id,
        ])->assertRedirect();
        $this->get(route('incidents.show', Incident::sole()))->assertSee('Power house');
    }

    public function test_people_can_look_but_only_managers_change_buildings(): void
    {
        $building = Building::factory()->create();
        $someone = User::factory()->create();

        $this->actingAs($someone)->get(route('buildings.show', $building))->assertOk()->assertDontSee('Remove this building');
        $this->post(route('buildings.store'), ['name' => 'X'])->assertForbidden();
        $this->delete(route('buildings.destroy', $building))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($someone->fresh())->get(route('buildings.index'))->assertForbidden();
    }

    public function test_the_building_page_lists_its_safety_records_that_need_attention(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('buildings.view', 'fire_safety.view', 'building_certificates.view')->create();
        $building = Building::factory()->create(['name' => 'North Depot']);
        $other = Building::factory()->create();

        FireDoor::create(['reference' => 'FD-01', 'building_id' => $building->id, 'location' => 'Stair A', 'rating' => 'FD30', 'inspect_months' => 6]);
        FireDoor::create(['reference' => 'FD-99', 'building_id' => $other->id, 'location' => 'Elsewhere', 'rating' => 'FD30', 'inspect_months' => 6]);
        FireExtinguisher::create(['code' => 'EX-1', 'type' => 'water', 'location' => 'Reception', 'building_id' => $building->id, 'last_serviced_on' => '2025-12-20']);
        BuildingCertificate::create(['building_id' => $building->id, 'kind' => 'gas_safety', 'reference' => 'GS-1', 'issued_on' => '2025-11-01', 'expires_on' => '2026-11-01', 'issued_by' => 'Gas Co', 'satisfactory' => true]);
        LiftingEquipment::create(['reference' => 'LE-1', 'name' => 'Goods hoist', 'kind' => 'hoist', 'building_id' => $building->id, 'swl_kg' => 500, 'exam_months' => 12]);

        $this->actingAs($viewer)->get(route('buildings.show', $building))->assertOk()
            ->assertSeeInOrder(['Safety records', 'Fire risk assessment', 'No fire risk assessment on file', 'No assessment',
                'Extinguishers', 'All in date', 'Fire doors', 'FD-01 · Stair A', 'Never checked', 'Certificates', 'Gas safety', 'Expired'])
            ->assertDontSee('FD-99')->assertDontSee('Goods hoist');

        $assessment = FireRiskAssessment::create(['building_id' => $building->id, 'assessed_on' => '2025-12-20', 'assessor' => 'Safe Ltd', 'risk_level' => 'medium', 'review_months' => 12, 'summary' => 'Fine']);
        $this->get(route('buildings.show', $building))->assertDontSee('No fire risk assessment on file')
            ->assertSee(route('fire-risk.show', $assessment), false);

        $this->actingAs(User::factory()->withPermissions('buildings.view')->create())->get(route('buildings.show', $building))->assertOk()->assertDontSee('Safety records');
    }
}
