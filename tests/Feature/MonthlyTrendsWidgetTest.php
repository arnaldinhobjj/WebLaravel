<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\Dashboard;
use App\Models\FirstAidTreatment;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\MaintenanceTask;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WorkPermit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MonthlyTrendsWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_counts_each_month_from_what_each_viewer_can_see(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $me = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'inspections.view')->create();
        Incident::factory()->create(['occurred_at' => '2026-12-02 10:00']);
        Incident::factory()->create(['occurred_at' => '2026-12-05 10:00']);
        Incident::factory()->create(['occurred_at' => '2026-10-15 10:00']);
        Incident::factory()->create(['occurred_at' => '2026-05-31 10:00']);
        $template = InspectionTemplate::factory()->create();
        Inspection::start($template, $me, ['due_on' => '2026-11-03'])->update(['completed_at' => '2026-11-04 08:00']);
        Inspection::start($template, $me, ['due_on' => '2026-11-10'])->update(['completed_at' => '2026-11-10 17:00']);

        $dashboard = Dashboard::factory()->create(['user_id' => $me->id]);
        $this->actingAs($me)->get(route('dashboards.edit', $dashboard))->assertSee('Trends by month');
        $this->post(route('dashboards.widgets.store', $dashboard), ['type' => 'monthly_trends'])->assertSessionHasNoErrors();
        $this->assertSame(DashboardWidgetType::MonthlyTrends, $dashboard->widgets()->sole()->type);

        $this->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Incidents reported', '3 in 6 months', 'July 2026: 0', 'October 2026: 1', 'December 2026: 2'])
            ->assertSeeInOrder(['Inspections done late', '1 in 6 months', 'November 2026: 1'])
            ->assertDontSee('Tickets opened');

        // Someone with tickets only sees the tickets they may open, and nothing else.
        $dashboard->update(['visibility' => DashboardVisibility::Shared]);
        $requester = User::factory()->withPermissions('tickets.view')->create();
        Ticket::factory()->create(['requester_id' => $requester->id]);
        Ticket::factory()->create();
        $this->actingAs($requester)->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Tickets opened', '1 in 6 months', 'December 2026: 1'])->assertDontSee('Incidents reported');

        $this->actingAs(User::factory()->create())->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSee(DashboardWidgetType::TREND_DENIED);

        $outsider = User::factory()->create();
        $own = Dashboard::factory()->create(['user_id' => $outsider->id]);
        $this->actingAs($outsider)->post(route('dashboards.widgets.store', $own), ['type' => 'monthly_trends'])
            ->assertSessionHasErrors(['type' => DashboardWidgetType::TREND_DENIED]);
    }

    public function test_first_aid_permits_and_late_maintenance_each_show_only_to_who_may_see_them(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $owner = User::factory()->withPermissions('first_aid.view')->create();
        FirstAidTreatment::create(['occurred_at' => '2026-11-03 10:00', 'patient_name' => 'Visitor', 'injury' => 'Cut', 'treatment' => 'Plaster', 'outcome' => 'work']);
        FirstAidTreatment::create(['occurred_at' => '2026-05-20 10:00', 'patient_name' => 'Visitor', 'injury' => 'Cut', 'treatment' => 'Plaster', 'outcome' => 'work']);
        WorkPermit::factory()->create(['status' => 'approved', 'decided_at' => '2026-12-01 08:00']);
        WorkPermit::factory()->create(['status' => 'closed', 'decided_at' => '2026-10-07 08:00']);
        WorkPermit::factory()->create(['status' => 'rejected', 'decided_at' => '2026-12-02 08:00']);
        WorkPermit::factory()->create(['status' => 'requested', 'decided_at' => null]);

        // Done on time, then two days after it fell due in October, and overdue again since 2 December. One was never done, one is due today. A log from before the due date was kept is judged by the one before it.
        $task = MaintenanceTask::factory()->create(['every_days' => 30, 'next_due_on' => '2026-10-01']);
        $task->markDone(Carbon::parse('2026-10-01'), $owner);
        $task->markDone(Carbon::parse('2026-11-02'), $owner);
        $older = MaintenanceTask::factory()->create(['every_days' => 7]);
        MaintenanceTask::factory()->create(['next_due_on' => '2026-09-15']);
        MaintenanceTask::factory()->create(['next_due_on' => '2026-12-10']);
        $older->logs()->create(['done_on' => '2026-08-01']);
        $older->logs()->create(['done_on' => '2026-08-12']);
        $older->logs()->create(['done_on' => '2026-08-19']);

        $dashboard = Dashboard::factory()->create(['user_id' => $owner->id]);
        $this->actingAs($owner)->post(route('dashboards.widgets.store', $dashboard), ['type' => 'monthly_trends'])->assertSessionHasNoErrors();
        $dashboard->update(['visibility' => DashboardVisibility::Shared]);
        $this->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['First aid given', '1 in 6 months', 'November 2026: 1'])
            ->assertDontSee('Permits approved')->assertDontSee('Maintenance overdue');

        $this->actingAs(User::factory()->withPermissions('work_permits.view')->create())->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Permits approved', '2 in 6 months', 'October 2026: 1', 'December 2026: 1'])->assertDontSee('First aid given');

        $this->actingAs(User::factory()->withPermissions('maintenance.view')->create())->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Maintenance overdue', '4 in 6 months', 'August 2026: 1', 'September 2026: 1', 'October 2026: 1', 'November 2026: 0', 'December 2026: 1'])->assertDontSee('Permits approved');
    }
}
