<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\AccessReview;
use App\Models\AsbestosItem;
use App\Models\BackupJob;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\ContinuityPlan;
use App\Models\Dashboard;
use App\Models\Defibrillator;
use App\Models\EmergencyLight;
use App\Models\EvacuationPlan;
use App\Models\FgasUnit;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\Forklift;
use App\Models\Fridge;
use App\Models\Ladder;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\PatAppliance;
use App\Models\PressureSystem;
use App\Models\RackingRun;
use App\Models\SafetyRole;
use App\Models\SafetyStation;
use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\Tag;
use App\Models\User;
use App\Models\Warehouse;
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

    public function test_checks_due_covers_the_newer_safety_registers(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $viewer = User::factory()->withPermissions('fire_safety.view', 'building_certificates.view', 'racking.view', 'forklifts.view', 'lev.view', 'peeps.view_all', 'safety_roles.view')->create();
        $building = Building::factory()->create();

        FireRiskAssessment::create(['building_id' => $building->id, 'assessed_on' => '2025-12-20', 'assessor' => 'J. Reid', 'risk_level' => 'tolerable', 'review_months' => 12]);
        BuildingCertificate::create(['building_id' => $building->id, 'kind' => 'eicr', 'issued_on' => '2021-12-01', 'expires_on' => '2026-12-01', 'satisfactory' => true]);
        $run = RackingRun::create(['reference' => 'AISLE 3']);
        $run->inspections()->create(['inspected_on' => '2026-12-01', 'kind' => 'expert', 'inspector' => 'R. Patel']);
        $run->damages()->create(['found_on' => '2026-12-05', 'position' => 'Bay 4', 'severity' => 'amber', 'description' => 'Bent upright']);
        Forklift::create(['reference' => 'FLT 1', 'kind' => 'counterbalance']);
        LevSystem::create(['reference' => 'LEV 4', 'name' => 'Battery bay', 'controls' => 'Hydrogen', 'exam_months' => 14]);
        EvacuationPlan::create(['user_id' => User::factory()->create()->id, 'needs' => ['hearing'], 'route' => 'Main door', 'reviewed_on' => '2025-12-20']);
        SafetyRole::create(['name' => 'First aider'])->targets()->create(['building_id' => $building->id, 'needed' => 2]);

        $dashboard = Dashboard::factory()->create(['user_id' => $viewer->id]);
        $this->actingAs($viewer)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'checks_due'])->assertSessionHasNoErrors();
        $this->get(route('dashboards.show', $dashboard))->assertOk()->assertSeeTextInOrder([
            'Fire risk assessments', '0 review or actions overdue', '1 review due in 30 days',
            'Building certificates', '1 expired or unsatisfactory', '0 expiring in 60 days',
            'Racking', '0 red damage or inspection overdue', '1 amber damage to repair',
            'Forklifts', '0 off road or licence expired', '1 not checked today',
            'Extraction (LEV)', '1 failed or overdue', '0 due in 30 days',
            'Evacuation plans', '0 review overdue or ended', '1 review due in 30 days',
            'Safety roles', '1 short of cover today', '0 certificates running out',
        ]);
    }

    public function test_checks_due_covers_plant_it_and_governance_registers(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $viewer = User::factory()->withPermissions('pressure.view', 'fgas.view', 'backups.view', 'access_reviews.view', 'continuity.view', 'legal.view', 'retention.view', 'stock.view')->create();

        PressureSystem::create(['reference' => 'PS 1', 'name' => 'Compressor', 'kind' => 'compressor', 'safe_limit_bar' => 10, 'exam_months' => 24]);
        FgasUnit::create(['reference' => 'AC 1', 'name' => 'Office', 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => 4])
            ->checks()->create(['checked_on' => '2026-01-01', 'engineer' => 'CoolAir', 'leak_found' => false]);
        $this->travelTo('2026-11-20 10:00:00');
        BackupJob::create(['name' => 'WMS database', 'covers' => 'WMS', 'destination' => 'Cloud storage', 'frequency' => 'daily', 'restore_test_every_months' => 6, 'status' => 'active']);
        ContinuityPlan::create(['title' => 'Loss of power', 'scenario' => 'Grid down', 'recovery_hours' => 4, 'first_steps' => 'Start the generator', 'test_every_months' => 12]);
        $this->travelTo('2026-12-10 10:00:00');
        AccessReview::create(['system' => 'Payroll', 'reviewer_id' => $viewer->id, 'due_on' => '2026-12-01', 'repeat_every_months' => 3, 'status' => 'open']);
        AccessReview::create(['system' => 'WMS', 'reviewer_id' => $viewer->id, 'due_on' => '2026-12-20', 'repeat_every_months' => 3, 'status' => 'open']);
        $item = StockItem::factory()->create();
        $warehouse = Warehouse::factory()->create();
        StockBatch::create(['stock_item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'lot_number' => 'A1', 'expires_on' => '2026-12-01', 'quantity' => 4, 'received_on' => '2026-06-01']);
        StockBatch::create(['stock_item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'lot_number' => 'A2', 'expires_on' => '2026-12-31', 'quantity' => 4, 'received_on' => '2026-06-01']);
        StockBatch::create(['stock_item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'lot_number' => 'A3', 'expires_on' => '2026-12-02', 'quantity' => 0, 'received_on' => '2026-06-01']);

        $dashboard = Dashboard::factory()->create(['user_id' => $viewer->id]);
        $this->actingAs($viewer)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'checks_due'])->assertSessionHasNoErrors();
        $this->get(route('dashboards.show', $dashboard))->assertOk()->assertSeeTextInOrder([
            'Pressure systems', '1 unsafe, no scheme or overdue', '0 due in 30 days',
            'F-gas', '0 leaking or check overdue', '1 due in 30 days',
            'Backups', '1 failing or check due', '1 restore test due',
            'Access reviews', '1 overdue', '1 due in 30 days',
            'Continuity tests', '1 test due', '0 due in 30 days',
            'Legal register', '0 falling short', '0 evaluation due',
            'Records retention', '0 disposal due', '0 review due',
            'Stock expiry', '1 batches past their date', '1 expire in 30 days',
        ]);
    }
}
