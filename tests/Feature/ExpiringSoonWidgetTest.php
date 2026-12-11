<?php

namespace Tests\Feature;

use App\Enums\DashboardVisibility;
use App\Enums\DashboardWidgetType;
use App\Models\Contract;
use App\Models\Dashboard;
use App\Models\Equipment;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiringSoonWidgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_what_runs_out_in_the_next_30_days_from_the_registers_each_viewer_can_see(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => ['dashboards.view', 'dashboards.create', 'dashboards.edit']]);
        $me = User::factory()->withPermissions('contracts.view')->create();
        Contract::factory()->create(['title' => 'Cleaning agreement', 'ends_on' => '2026-12-20', 'notice_days' => 0]);
        Contract::factory()->create(['title' => 'Phone lines', 'ends_on' => '2026-12-11', 'notice_days' => 0]);
        Contract::factory()->create(['title' => 'Far off lease', 'ends_on' => '2027-02-01', 'notice_days' => 0]);
        Equipment::factory()->create(['name' => 'Secret drill', 'warranty_ends_on' => '2026-12-12']);

        $dashboard = Dashboard::factory()->create(['user_id' => $me->id]);
        $this->actingAs($me)->get(route('dashboards.edit', $dashboard))->assertSee('Expiring soon');
        $this->post(route('dashboards.widgets.store', $dashboard), ['type' => 'expiring_soon'])->assertSessionHasNoErrors();
        $this->assertSame(DashboardWidgetType::ExpiringSoon, $dashboard->widgets()->sole()->type);

        $this->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSeeInOrder(['Expiring soon', 'Phone lines', 'Tomorrow', 'Cleaning agreement', 'In 10 days'])
            ->assertDontSee('Far off lease')->assertDontSee('Secret drill')->assertDontSee('on the Expiring soon report');

        foreach (range(1, DashboardWidgetType::EXPIRING_ROWS) as $n) {
            Contract::factory()->create(['title' => "Lease {$n}", 'ends_on' => '2026-12-25', 'notice_days' => 0]);
        }
        $this->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSee('All '.(DashboardWidgetType::EXPIRING_ROWS + 2).' on the Expiring soon report')
            ->assertSee(route('reports.expiring', ['days' => 30]));

        // Someone who sees none of the registers gets told so rather than shown the list.
        $dashboard->update(['visibility' => DashboardVisibility::Shared]);
        $this->actingAs(User::factory()->create())->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSee('You don’t have access to any of the registers with end dates.')->assertDontSee('Phone lines');

        $outsider = User::factory()->create();
        $own = Dashboard::factory()->create(['user_id' => $outsider->id]);
        $this->actingAs($outsider)->post(route('dashboards.widgets.store', $own), ['type' => 'expiring_soon'])
            ->assertSessionHasErrors(['type' => 'You don’t have access to any of the registers with end dates.']);
    }
}
