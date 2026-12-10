<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\FgasUnit;
use App\Models\Gift;
use App\Models\Supplier;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_registers_export_as_csv_for_those_who_may_see_them(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $buyer = User::factory()->withPermissions('contracts.view', 'fgas.view')->create(['name' => 'Priya Natarajan']);

        Contract::factory()->create(['supplier_id' => Supplier::factory()->create(['name' => 'Apex Lifts'])->id, 'title' => 'Lift maintenance', 'reference' => '=HYPERLINK("x")',
            'starts_on' => '2025-01-01', 'ends_on' => '2026-01-01', 'notice_days' => 30, 'auto_renews' => true, 'renewal_months' => 12, 'annual_value_cents' => 480000, 'owner_id' => $buyer->id]);
        $unit = FgasUnit::create(['reference' => 'AC 1', 'name' => 'Server room', 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => 4.2]);
        $unit->checks()->create(['checked_on' => '2026-03-01', 'engineer' => 'CoolAir', 'leak_found' => true, 'repaired' => true, 'refilled_kg' => 1.5, 'notes' => 'Joint']);
        $unit->checks()->create(['checked_on' => '2025-03-01', 'engineer' => 'CoolAir', 'leak_found' => false, 'refilled_kg' => 9]);
        Gift::create(['user_id' => $buyer->id, 'direction' => 'received', 'kind' => 'hospitality', 'counterparty' => 'Apex Lifts', 'description' => 'Box at the match', 'value_cents' => 25000, 'occurred_on' => '2026-11-02', 'status' => 'pending']);

        $this->actingAs($buyer);
        $contracts = explode("\n", trim($this->get(route('reports.exports.register', 'contracts'))->assertOk()->assertDownload('contracts-2026-12-10.csv')->streamedContent()));
        $this->assertSame('Title,Supplier,Reference,Starts,"Current term ends","Notice (days)","Notice by","Renews by itself","Renews for (months)","Yearly value",Owner,State', $contracts[0]);
        $this->assertSame('"Lift maintenance","Apex Lifts","\'=HYPERLINK(""x"")",2025-01-01,2027-01-01,30,2026-12-02,yes,12,4800.00,"Priya Natarajan","Renews 1 Jan 2027"', $contracts[1]);

        $fgas = explode("\n", trim($this->get(route('reports.exports.register', 'fgas'))->assertOk()->streamedContent()));
        $this->assertSame('"AC 1","Server room",,R410A,2088,4.2,8.77,no,12,2026-03-01,2026-04-01,Leak,1.5,', $fgas[1]);

        $this->get(route('reports.exports.register', 'gifts'))->assertForbidden();
        $this->get(route('reports.exports.register', 'payroll'))->assertNotFound();

        $this->get(route('reports.exports'))->assertOk()
            ->assertSee(route('reports.exports.register', 'contracts'))->assertSee(route('reports.exports.register', 'fgas'))
            ->assertDontSee(route('reports.exports.register', 'gifts'))->assertDontSee(route('reports.exports.register', 'insurance'))
            ->assertSee(route('reports.expiring.export', ['days' => 90]));

        $officer = User::factory()->withPermissions('gifts.manage')->create();
        $gifts = $this->actingAs($officer)->get(route('reports.exports.register', 'gifts'))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-11-02,"Priya Natarajan","Offered to me",Hospitality,"Apex Lifts",,"Box at the match",250.00,,Waiting', $gifts);
    }
}
