<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\AsbestosItem;
use App\Models\Dashboard;
use App\Models\Defibrillator;
use App\Models\EmergencyLight;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\Fridge;
use App\Models\Ladder;
use App\Models\LiftingEquipment;
use App\Models\PatAppliance;
use App\Models\SafetyStation;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChecksDueWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_checks_due_counts_each_register_the_viewer_may_see(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $facilities = User::factory()->withPermissions('dashboards.share', 'pat.view', 'fire_safety.view', 'asbestos.view', 'lifting.view', 'fridges.view')->create();

        PatAppliance::create(['asset_code' => 'PAT-0001', 'description' => 'Never tested', 'retest_months' => 12]);
        $kettle = PatAppliance::create(['asset_code' => 'PAT-0002', 'description' => 'Kettle', 'retest_months' => 12]);
        $kettle->tests()->create(['tested_on' => '2025-12-20', 'passed' => true, 'tested_by' => 'Sparks Ltd']);
        FireExtinguisher::create(['code' => 'FE-01', 'type' => 'co2', 'location' => 'Server room', 'last_serviced_on' => '2025-11-01']);
        FireExtinguisher::create(['code' => 'FE-02', 'type' => 'foam', 'location' => 'Bay 1', 'last_serviced_on' => '2026-06-01']);
        $board = AsbestosItem::create(['reference' => 'ACM-01', 'material' => 'Board', 'location' => 'Plant room', 'reinspect_months' => 12, 'condition' => 'good']);
        $board->inspections()->create(['inspected_on' => '2026-01-01', 'condition' => 'damaged', 'inspected_by' => 'Surveyor', 'note' => 'Cracked']);
        LiftingEquipment::create(['reference' => 'LE-01', 'name' => 'Sling', 'kind' => 'accessory', 'swl_kg' => 1000, 'exam_months' => 6]);
        $fridge = Fridge::create(['name' => 'Canteen fridge', 'kind' => 'fridge', 'min_c' => 0, 'max_c' => 5]);
        $fridge->readings()->create(['taken_at' => '2026-12-09 08:00', 'temperature_c' => 9, 'in_range' => false, 'action' => 'Door left open']);
        Fridge::create(['name' => 'Freezer', 'kind' => 'freezer', 'min_c' => -25, 'max_c' => -18]);

        $dashboard = Dashboard::factory()->create(['user_id' => $facilities->id, 'visibility' => DashboardVisibility::Shared]);
        $this->actingAs($facilities)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'checks_due'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(DashboardWidgetType::ChecksDue, $dashboard->widgets()->sole()->type);

        $this->get(route('dashboards.show', $dashboard))->assertOk()->assertSeeTextInOrder([
            'Checks due',
            'PAT testing', '1 overdue or failed', '1 due in 30 days',
            'Extinguishers', '1 service overdue', '0 due in 30 days',
            'Asbestos', '1 overdue or damaged', '0 due in 30 days',
            'Lifting equipment', '1 not to be used', '0 due in 30 days',
            'Fridges', '1 out of range', '1 not read today',
        ]);

        // Someone who sees only PAT testing gets only that row.
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit', 'pat.view']]);
        $tester = User::factory()->create();
        $this->actingAs($tester)->get(route('dashboards.show', $dashboard))->assertOk()->assertSeeText('PAT testing')->assertDontSeeText('Extinguishers')->assertDontSeeText('Fridges');

        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('dashboards.show', $dashboard))->assertOk()->assertSee('You don’t have access to any of the safety registers.');
        $own = Dashboard::factory()->create(['user_id' => $outsider->id]);
        $this->post(route('dashboards.widgets.store', $own), ['type' => 'checks_due'])->assertSessionHasErrors(['type' => 'You don’t have access to any of the safety registers.']);
    }

    public function test_checks_due_covers_lighting_doors_ladders_defibrillators_and_safety_stations(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $viewer = User::factory()->withPermissions('fire_safety.view', 'ladders.view', 'defibrillators.view', 'safety_stations.view')->create();

        EmergencyLight::create(['reference' => 'EL-01', 'kind' => 'maintained', 'location' => 'Stair 1']);
        $door = FireDoor::create(['reference' => 'FD-01', 'location' => 'Stair 1', 'rating' => 'FD30', 'inspect_months' => 6]);
        $door->inspections()->create(['inspected_on' => '2026-06-15', 'passed' => true]);
        $ladder = Ladder::create(['reference' => 'LAD-01', 'kind' => 'stepladder', 'inspect_months' => 6]);
        $ladder->inspections()->create(['inspected_on' => '2026-12-01', 'passed' => false, 'faults' => ['feet']]);
        $aed = Defibrillator::create(['reference' => 'AED-01', 'location' => 'Reception', 'pads_expire_on' => '2026-12-20']);
        $aed->checks()->create(['checked_on' => '2026-12-09', 'passed' => true]);
        $kit = SafetyStation::create(['reference' => 'SK-01', 'kind' => 'spill_oil', 'location' => 'Goods in', 'expires_on' => '2027-06-01']);
        $kit->checks()->create(['checked_on' => '2026-11-15', 'passed' => true]);

        $dashboard = Dashboard::factory()->create(['user_id' => $viewer->id]);
        $this->actingAs($viewer)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'checks_due'])->assertSessionHasNoErrors();
        $this->get(route('dashboards.show', $dashboard))->assertOk()->assertSeeTextInOrder([
            'Emergency lighting', '1 failed or overdue', '0 due in 7 days',
            'Fire doors', '0 failed or overdue', '1 due in 14 days',
            'Ladders', '1 not to be used', '0 due in 14 days',
            'Defibrillators', '0 not ready or check overdue', '1 pads or battery expiring',
            'Eyewash and spill kits', '0 failed, expired or overdue', '1 due soon or expiring',
        ]);
    }
}
