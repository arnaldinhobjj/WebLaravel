<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\Dashboard;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee('You don’t have access to tickets, incidents or inspections.');

        $outsider = User::factory()->create();
        $own = Dashboard::factory()->create(['user_id' => $outsider->id]);
        $this->actingAs($outsider)->post(route('dashboards.widgets.store', $own), ['type' => 'monthly_trends'])
            ->assertSessionHasErrors(['type' => 'You don’t have access to tickets, incidents or inspections.']);
    }
}
