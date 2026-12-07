<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\WasteCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WasteTest extends TestCase
{
    use RefreshDatabase;

    public function test_collections_add_up_by_month_with_a_recycling_rate_and_export(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('waste.view', 'waste.create', 'waste.delete')->create();

        $this->actingAs($manager)->post(route('waste.store'), ['collected_on' => '2026-11-03', 'stream' => 'cardboard', 'weight_kg' => '300', 'contractor' => 'GreenCycle', 'transfer_note' => 'WTN-1001'])
            ->assertSessionHas('status', 'Logged 300.0 kg of Cardboard and paper on 3 Nov 2026.');
        $this->post(route('waste.store'), ['collected_on' => '2026-11-20', 'stream' => 'general', 'weight_kg' => '100'])->assertSessionHasNoErrors();
        $this->post(route('waste.store'), ['collected_on' => '2026-12-01', 'stream' => 'metal', 'weight_kg' => '50.5'])->assertSessionHasNoErrors();
        $this->post(route('waste.store'), ['collected_on' => '2025-06-01', 'stream' => 'general', 'weight_kg' => '80'])->assertSessionHasNoErrors();
        $this->post(route('waste.store'), ['collected_on' => '2026-12-08', 'stream' => 'general', 'weight_kg' => '1'])
            ->assertSessionHasErrors(['collected_on' => 'Log a collection once it has happened.']);
        $this->post(route('waste.store'), ['collected_on' => '2026-12-01', 'stream' => 'general', 'weight_kg' => '0'])->assertSessionHasErrors('weight_kg');

        $totals = WasteCollection::monthlyTotals(WasteCollection::whereYear('collected_on', 2026)->get());
        $this->assertSame(400.0, $totals[11]['total']);
        $this->assertSame(75.0, $totals[11]['rate']);
        $this->assertSame(100.0, $totals[12]['rate']);

        $this->get(route('waste.index'))->assertOk()->assertSee('0.45 tonnes')->assertSee('77.8%')->assertSee('0% in 2025');

        $csv = $this->get(route('waste.export', ['year' => 2026]))->assertOk()->streamedContent();
        $rows = array_map(str_getcsv(...), array_filter(explode("\n", $csv)));
        $this->assertCount(4, $rows);
        $this->assertSame(['2026-11-03', 'Cardboard and paper', 'Yes', '300.0', 'GreenCycle', 'WTN-1001', '', '', $manager->name], $rows[1]);
    }

    public function test_people_without_permission_cannot_log_or_see(): void
    {
        $viewer = User::factory()->withPermissions('waste.view')->create();
        $this->actingAs($viewer)->get(route('waste.index'))->assertOk()->assertDontSee('Log a collection');
        $this->post(route('waste.store'), ['collected_on' => '2026-12-01', 'stream' => 'general', 'weight_kg' => '5'])->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('waste.index'))->assertForbidden();
    }
}
