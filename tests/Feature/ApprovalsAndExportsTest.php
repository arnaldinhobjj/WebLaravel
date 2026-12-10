<?php

namespace Tests\Feature;

use App\Enums\DashboardWidgetType;
use App\Enums\WidgetScope;
use App\Models\Dashboard;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\StockItem;
use App\Models\Tag;
use App\Models\Timesheet;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DashboardTables\TableSources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalsAndExportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_inbox_lists_what_waits_for_my_decision_but_not_my_own(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $approver = User::factory()->withPermissions('purchase_orders.view', 'purchase_orders.approve', 'invoices.view', 'invoices.approve')->create();

        PurchaseOrder::factory()->submitted()->create(['title' => 'Radio batteries']);
        PurchaseOrder::factory()->submitted()->create(['title' => 'My own order', 'requested_by_id' => $approver->id]);
        PurchaseOrder::factory()->create(['title' => 'Still a draft']);
        Invoice::factory()->create(['number' => 'NF-7741']);
        Invoice::factory()->create(['number' => 'MINE-1', 'logged_by_id' => $approver->id]);
        Invoice::factory()->create(['number' => 'PAID-1', 'status' => 'paid']);

        $this->actingAs($approver)->get(route('approvals.index'))->assertOk()
            ->assertSee('Radio batteries')->assertDontSee('My own order')->assertDontSee('Still a draft')
            ->assertSee('NF-7741')->assertDontSee('MINE-1')->assertDontSee('PAID-1')
            ->assertSee('<span class="nav-badge">2</span>', false);

        $invoicesOnly = User::factory()->withPermissions('invoices.view', 'invoices.approve')->create();
        $this->actingAs($invoicesOnly)->get(route('approvals.index'))->assertOk()->assertSee('NF-7741')->assertSee('MINE-1')->assertDontSee('Radio batteries');

        $this->actingAs(User::factory()->withPermissions('purchase_orders.view')->create())->get(route('approvals.index'))->assertForbidden();
    }

    public function test_managers_see_their_teams_timesheets_and_training_and_planners_see_taken_swaps(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $manager = User::factory()->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'manager_id' => $manager->id]);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()->assertSee('Nothing is waiting for you.');

        $timesheet = Timesheet::create(['user_id' => $tom->id, 'week_starts_on' => '2026-11-30', 'status' => 'submitted', 'submitted_at' => now()]);
        Timesheet::create(['user_id' => $sam->id, 'week_starts_on' => '2026-11-30', 'status' => 'submitted', 'submitted_at' => now()]);
        Timesheet::create(['user_id' => $tom->id, 'week_starts_on' => '2026-12-07', 'status' => 'draft']);
        $request = TrainingRequest::create(['user_id' => $tom->id, 'title' => 'Forklift refresher', 'reason' => 'Licence due', 'status' => 'pending']);
        TrainingRequest::create(['user_id' => $sam->id, 'title' => 'Excel course', 'reason' => 'Reports', 'status' => 'pending']);

        $this->get(route('approvals.index'))->assertOk()
            ->assertSeeInOrder(['Timesheets', 'Tom Achebe', 'w/c 30 Nov 2026', route('timesheets.show', $timesheet), 'Training requests', 'Forklift refresher', route('training-requests.show', $request)])
            ->assertDontSee('Sam Okafor')->assertDontSee('Excel course')->assertDontSee('id="shift-swaps"', false)
            ->assertSee('<span class="nav-badge">2</span>', false);

        $planner = User::factory()->withPermissions('shifts.view', 'shifts.edit')->create();
        $shift = Shift::create(['user_id' => $tom->id, 'starts_at' => '2026-12-14 06:00', 'ends_at' => '2026-12-14 14:00']);
        ShiftSwap::create(['shift_id' => $shift->id, 'from_user_id' => $tom->id, 'taken_by_id' => $sam->id, 'status' => 'taken']);
        ShiftSwap::create(['shift_id' => $shift->id, 'from_user_id' => $tom->id, 'status' => 'offered']);
        $this->actingAs($planner)->get(route('approvals.index'))->assertOk()
            ->assertSeeInOrder(['id="shift-swaps"', 'Mon 14 Dec', 'Tom Achebe', 'Sam Okafor'], false)->assertDontSee('Forklift refresher')
            ->assertSee('<span class="nav-badge">1</span>', false);

        $this->actingAs($sam)->get(route('approvals.index'))->assertForbidden();
    }

    public function test_the_exports_page_lists_only_the_exports_i_may_download(): void
    {
        $person = User::factory()->withPermissions('tickets.view', 'stock.view')->create();

        $this->actingAs($person)->get(route('reports.exports'))->assertOk()
            ->assertSee(route('tickets.export', ['status' => 'all']))->assertSee(route('stock.export'))
            ->assertSee(route('reports.training-gaps.export'))
            ->assertDontSee(route('invoices.export'))->assertDontSee(route('reports.compliance.export'))->assertDontSee(route('expenses.totals.export'));

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('reports.exports'))->assertForbidden();
    }

    public function test_dashboard_tables_show_stock_orders_and_invoices_waiting_for_me(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        $me = User::factory()->withPermissions('dashboards.view', 'stock.view', 'purchase_orders.view', 'purchase_orders.approve', 'invoices.view', 'invoices.approve')->create();
        $dashboard = Dashboard::factory()->for($me, 'owner')->create();
        $tables = app(TableSources::class);
        foreach (['stock', 'purchase_orders', 'invoices'] as $source) {
            $dashboard->addWidget(DashboardWidgetType::Table, WidgetScope::Everyone, null, $tables->find($source)->defaultSettings($me));
        }

        $main = Warehouse::factory()->create();
        StockItem::factory()->create(['name' => 'Cable ties', 'min_level' => 10])->record('in', $main->id, 3, null, null, null);
        StockItem::factory()->create(['name' => 'Plenty of bolts', 'min_level' => 1])->record('in', $main->id, 30, null, null, null);
        PurchaseOrder::factory()->submitted()->create(['title' => 'Radio batteries']);
        PurchaseOrder::factory()->submitted()->create(['title' => 'My own order', 'requested_by_id' => $me->id]);
        Invoice::factory()->create(['number' => 'NF-7741']);
        Invoice::factory()->create(['number' => 'MINE-1', 'logged_by_id' => $me->id]);

        $this->actingAs($me)->get(route('dashboards.show', $dashboard))->assertOk()
            ->assertSee('Cable ties')->assertDontSee('Plenty of bolts')
            ->assertSee('Radio batteries')->assertDontSee('My own order')
            ->assertSee('NF-7741')->assertDontSee('MINE-1');

        // Shared with someone who can't approve, the approval filters aren't theirs to use.
        $viewer = User::factory()->withPermissions('stock.view', 'invoices.view')->create();
        $this->assertSame(['denied' => 'This table uses a filter that isn’t available to you.'], $tables->find('invoices')->table($viewer, $tables->find('invoices')->defaultSettings($me)));
        $this->assertArrayNotHasKey('for_me', $tables->find('invoices')->filters($viewer)['tab']['options']);
        $this->assertFalse($tables->find('purchase_orders')->isAvailableTo($viewer));
    }
}
