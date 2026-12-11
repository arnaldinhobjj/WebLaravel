<?php

namespace Tests\Feature;

use App\Models\AccessCredential;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\FgasUnit;
use App\Models\FireRiskAssessment;
use App\Models\Incident;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\MaintenanceTask;
use App\Models\Meter;
use App\Models\PatrolRoute;
use App\Models\PressureSystem;
use App\Models\RackingRun;
use App\Models\Tag;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ComplianceReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ComplianceReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
    }

    public function test_the_figures_count_what_is_out_of_date_or_open(): void
    {
        $person = User::factory()->create();
        $record = TrainingRecord::factory()->create(['user_id' => $person->id, 'completed_on' => '2025-11-01', 'expires_on' => '2026-11-01']);
        TrainingRecord::factory()->create(['user_id' => $person->id, 'training_course_id' => TrainingRecord::factory()->create()->training_course_id, 'completed_on' => '2026-12-01']);
        $late = MaintenanceTask::factory()->create(['next_due_on' => '2026-12-01']);
        MaintenanceTask::factory()->create();
        Incident::factory()->create(['severity' => 'high', 'occurred_at' => '2026-12-02 09:00:00']);
        Incident::factory()->create(['type' => 'injury', 'status' => 'closed', 'occurred_at' => '2026-11-24 15:00:00']);
        PatrolRoute::factory()->create()->patrols()->create(['user_id' => $person->id, 'started_at' => '2026-11-30 08:00:00', 'finished_at' => '2026-11-30 09:00:00', 'missed_count' => 2]);
        Meter::factory()->create()->readings()->create(['read_on' => '2026-10-01', 'value' => 100]);
        AccessCredential::factory()->create(['user_id' => $person->id, 'expires_on' => '2026-11-30']);

        $figures = collect(app(ComplianceReport::class)->figures())->keyBy('key');

        $this->assertSame(
            ['training' => 1, 'maintenance' => 1, 'incidents' => 1, 'injury' => 10, 'patrols' => 2, 'meters' => 1, 'access' => 1],
            $figures->only(['training', 'maintenance', 'incidents', 'injury', 'patrols', 'meters', 'access'])->map(fn (array $figure) => $figure['value'])->all(),
        );
        $this->assertTrue($figures->only(['training', 'maintenance', 'incidents', 'injury', 'patrols', 'meters', 'access'])->every(fn (array $figure) => $figure['attention']));
        $this->assertSame('1 high or critical.', $figures['incidents']['detail']);

        $record->delete();
        $late->update(['next_due_on' => '2026-12-20']);
        $this->assertFalse(collect(app(ComplianceReport::class)->figures())->keyBy('key')['maintenance']['attention']);
    }

    public function test_the_figures_cover_certificates_fire_risk_examinations_fgas_and_racking(): void
    {
        $workshop = Building::factory()->create(['name' => 'Workshop']);
        $store = Building::factory()->create(['name' => 'Store']);
        $certificate = fn (string $kind, string $issued, string $expires, bool $satisfactory = true) => BuildingCertificate::create(['building_id' => $workshop->id, 'kind' => $kind, 'issued_on' => $issued, 'expires_on' => $expires, 'satisfactory' => $satisfactory]);
        $certificate('gas_safety', '2025-11-01', '2026-11-01');
        $certificate('eicr', '2026-06-01', '2031-06-01', false);
        $certificate('epc', '2016-01-01', '2026-01-01');
        $certificate('epc', '2026-01-02', '2036-01-02');

        $assessment = FireRiskAssessment::create(['building_id' => $workshop->id, 'assessed_on' => '2025-10-01', 'assessor' => 'SafeCo', 'risk_level' => 'moderate', 'review_months' => 12]);
        $assessment->actions()->create(['description' => 'Fix the door closer', 'priority' => 'high', 'due_on' => '2026-11-01']);

        LiftingEquipment::create(['reference' => 'L1', 'name' => 'Hoist', 'kind' => 'hoist', 'building_id' => $workshop->id, 'swl_kg' => 500, 'exam_months' => 12]);
        LevSystem::create(['reference' => 'X1', 'name' => 'Booth', 'controls' => 'Spray', 'exam_months' => 14])
            ->examinations()->create(['examined_on' => '2026-06-01', 'examiner' => 'AirTest', 'passed' => true]);
        PressureSystem::create(['reference' => 'P1', 'name' => 'Compressor', 'kind' => 'compressor', 'safe_limit_bar' => 10, 'exam_months' => 24]);
        FgasUnit::create(['reference' => 'AC1', 'name' => 'Office AC', 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => 250, 'has_leak_detection' => false])
            ->checks()->create(['checked_on' => '2026-11-20', 'engineer' => 'CoolAir', 'leak_found' => true, 'notes' => 'Valve']);
        RackingRun::create(['warehouse_id' => Warehouse::factory()->create()->id, 'reference' => 'A', 'description' => 'Aisle A']);

        $figures = collect(app(ComplianceReport::class)->figures())->keyBy('key');

        $this->assertSame(
            ['certificates' => 2, 'fire_risk' => 2, 'lifting' => 1, 'lev' => 0, 'pressure' => 1, 'fgas' => 1, 'racking' => 1],
            $figures->only(['certificates', 'fire_risk', 'lifting', 'lev', 'pressure', 'fgas', 'racking'])->map(fn (array $figure) => $figure['value'])->all(),
        );
        $this->assertSame('1 expired, 1 unsatisfactory.', $figures['certificates']['detail']);
        $this->assertSame('1 review overdue, 1 building without one, 1 action overdue.', $figures['fire_risk']['detail']);
        $this->assertSame('1 not examined.', $figures['lifting']['detail']);
        $this->assertSame('Every system passed and is in date.', $figures['lev']['detail']);
        $this->assertFalse($figures['lev']['attention']);
        $this->assertSame('1 without a written scheme.', $figures['pressure']['detail']);
        $this->assertSame('1 leaking, 1 without the leak detection they need.', $figures['fgas']['detail']);
        $this->assertSame('1 not inspected.', $figures['racking']['detail']);
    }

    public function test_the_page_links_only_to_lists_you_may_open_and_exports_the_trend(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        Incident::factory()->create(['type' => 'injury', 'occurred_at' => '2026-10-15 09:00:00']);
        MaintenanceTask::factory()->create()->logs()->create(['done_on' => '2026-12-01']);

        $auditor = User::factory()->withPermissions('reports.compliance')->create();
        $this->actingAs($auditor->fresh())->get(route('reports.compliance'))
            ->assertOk()->assertSee('Days since the last injury')->assertSee('Last on 15 Oct 2026.')->assertDontSee('Open the list');

        $manager = User::factory()->withPermissions('reports.compliance', 'incidents.view')->create();
        $this->actingAs($manager->fresh())->get(route('reports.compliance'))
            ->assertSee(route('incidents.index', ['tab' => 'all', 'type' => 'injury']))
            ->assertDontSee(route('maintenance.index'), false);

        $csv = $this->get(route('reports.compliance.export'))->streamedContent();
        $this->assertStringContainsString('"Days since the last injury",50,no,"Last on 15 Oct 2026."', $csv);
        $this->assertStringContainsString('Month,2026-07,2026-08,2026-09,2026-10,2026-11,2026-12', $csv);
        $this->assertStringContainsString('Injuries,0,0,0,1,0,0', $csv);
        $this->assertStringContainsString('"Maintenance done",0,0,0,0,0,1', $csv);

        $this->actingAs(User::factory()->create()->fresh())->get(route('reports.compliance'))->assertForbidden();
    }
}
