<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Tag;
use App\Models\User;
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

    public function test_the_exports_page_lists_only_the_exports_i_may_download(): void
    {
        $person = User::factory()->withPermissions('tickets.view', 'stock.view')->create();

        $this->actingAs($person)->get(route('reports.exports'))->assertOk()
            ->assertSee(route('tickets.export', ['status' => 'all']))->assertSee(route('stock.export'))
            ->assertDontSee(route('invoices.export'))->assertDontSee(route('reports.compliance.export'));

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('reports.exports'))->assertForbidden();
    }
}
