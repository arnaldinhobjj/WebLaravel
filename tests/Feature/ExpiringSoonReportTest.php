<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\Contract;
use App\Models\Equipment;
use App\Models\InsurancePolicy;
use App\Models\RightToWorkCheck;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiringSoonReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_what_runs_out_soon_from_the_registers_the_viewer_can_see(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('building_certificates.view', 'contracts.view', 'insurance.view', 'right_to_work.view')->create();

        $building = Building::factory()->create(['name' => 'Workshop']);
        $certificate = fn (string $kind, string $issued, string $expires) => BuildingCertificate::create(['building_id' => $building->id, 'kind' => $kind, 'issued_on' => $issued, 'expires_on' => $expires, 'satisfactory' => true]);
        $certificate('gas_safety', '2025-12-01', '2026-12-01');
        $certificate('gas_safety', '2026-11-20', '2026-12-20');
        $certificate('eicr', '2021-09-01', '2026-09-01');
        $certificate('epc', '2020-01-01', '2030-01-01');

        Contract::factory()->create(['title' => 'Cleaning agreement', 'ends_on' => '2027-01-05', 'notice_days' => 30]);
        Contract::factory()->create(['title' => 'Old lease', 'ends_on' => '2026-11-30']);
        Contract::factory()->create(['title' => 'Phone lines', 'ends_on' => '2025-12-25', 'auto_renews' => true, 'renewal_months' => 12, 'notice_days' => 0]);

        $policy = fn (string $kind, string $ends) => InsurancePolicy::create(['kind' => $kind, 'insurer' => ucfirst($kind).' Mutual', 'policy_number' => strtoupper($kind).'-1', 'starts_on' => '2025-01-01', 'ends_on' => $ends, 'premium_cents' => 100]);
        $policy('cyber', '2026-11-01');
        $policy('motor', '2026-06-01');

        $permitted = User::factory()->create(['name' => 'Ola Visa']);
        RightToWorkCheck::create(['user_id' => $permitted->id, 'checked_on' => '2025-02-01', 'method' => 'online', 'document' => 'evisa', 'expires_on' => '2027-01-25']);

        // Registers the viewer can't see stay out.
        $supplier = Supplier::factory()->create(['name' => 'Hidden Haulage']);
        SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => array_key_first(SupplierCertificate::TYPES), 'expires_on' => '2026-12-15']);
        Equipment::factory()->create(['name' => 'Secret drill', 'warranty_ends_on' => '2026-12-12']);

        $this->actingAs($viewer)->get(route('reports.expiring'))->assertOk()
            ->assertSeeInOrder(['Already run out', '2', 'Next 30 days', '3', 'In all', '6'])
            ->assertSeeInOrder([
                '1 Sep 2026', 'Ran out 100 days ago', 'Electrical installation (EICR)', 'Building certificates', 'Workshop',
                '1 Nov 2026', 'Ran out 39 days ago', 'Cyber · Cyber Mutual', 'Insurance',
                '20 Dec 2026', 'In 10 days', 'Gas safety', 'Workshop',
                '25 Dec 2026', 'In 15 days', 'Phone lines', 'Renews by itself',
                '5 Jan 2027', 'In 26 days', 'Cleaning agreement', 'Ends · notice by 6 Dec 2026',
                '25 Jan 2027', 'In 46 days', 'Ola Visa', 'Right to work',
            ])
            ->assertDontSee('1 Dec 2026')
            ->assertDontSee('Energy performance')
            ->assertDontSee('Old lease')
            ->assertDontSee('Motor fleet')
            ->assertDontSee('Hidden Haulage')
            ->assertDontSee('Secret drill')
            ->assertDontSee('Supplier certificates');

        $this->get(route('reports.expiring', ['days' => 30, 'source' => 'contracts']))->assertOk()
            ->assertSee('Phone lines')->assertSee('Cleaning agreement')
            ->assertDontSee('Ola Visa')->assertDontSee('Gas safety · ');

        // A register the viewer can't see is ignored rather than shown.
        $this->get(route('reports.expiring', ['source' => 'warranties']))->assertOk()->assertSee('Ola Visa')->assertDontSee('Secret drill');

        $csv = $this->get(route('reports.expiring.export', ['days' => 90]))->assertOk()->streamedContent();
        $this->assertSame([
            '"Runs out","Days left",Register,What,Detail,Link',
            '2026-09-01,-100,"Building certificates","Electrical installation (EICR)",Workshop,'.route('building-certificates.show', BuildingCertificate::where('kind', 'eicr')->first()),
        ], array_slice(explode("\n", trim($csv)), 0, 2));
        $this->assertStringContainsString('Ola Visa', $csv);
    }

    public function test_people_who_see_none_of_the_registers_dont_get_the_report(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $nobody = User::factory()->withPermissions('tickets.view')->create();

        $this->actingAs($nobody)->get(route('reports.expiring'))->assertForbidden();
        $this->get(route('reports.expiring.export'))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('reports.expiring'));

        $reader = User::factory()->withPermissions('parking.view')->create();
        $this->actingAs($reader)->get(route('reports.expiring'))->assertOk()->assertSee('Nothing runs out in the next 60 days.');
        $this->get(route('dashboard'))->assertSee(route('reports.expiring'));
    }
}
