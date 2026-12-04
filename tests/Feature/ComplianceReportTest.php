<?php

namespace Tests\Feature;

use App\Models\AccessCredential;
use App\Models\Incident;
use App\Models\MaintenanceTask;
use App\Models\Meter;
use App\Models\PatrolRoute;
use App\Models\Tag;
use App\Models\TrainingRecord;
use App\Models\User;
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
            $figures->map(fn (array $figure) => $figure['value'])->all(),
        );
        $this->assertTrue($figures->every(fn (array $figure) => $figure['attention']));
        $this->assertSame('1 high or critical.', $figures['incidents']['detail']);

        $record->delete();
        $late->update(['next_due_on' => '2026-12-20']);
        $this->assertFalse(collect(app(ComplianceReport::class)->figures())->keyBy('key')['maintenance']['attention']);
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
