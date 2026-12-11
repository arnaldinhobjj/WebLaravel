<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_newest_certificate_of_each_kind_is_in_force_until_it_expires(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $lab = Building::factory()->create(['name' => 'Radiation lab']);
        $this->actingAs(User::factory()->withPermissions('building_certificates.view', 'building_certificates.edit')->create());

        $this->post(route('building-certificates.store'), ['building_id' => $lab->id, 'kind' => 'gas_safety', 'issued_on' => '2026-01-20', 'outcome' => 'satisfactory', 'issued_by' => 'Gas Safe 123456'])
            ->assertSessionHas('status', 'Gas safety recorded for Radiation lab. It expires on 20 Jan 2027.');
        $this->post(route('building-certificates.store'), ['building_id' => $lab->id, 'kind' => 'eicr', 'issued_on' => '2026-03-01', 'outcome' => 'unsatisfactory'])
            ->assertSessionHasErrors(['notes' => 'Say what was found unsatisfactory.'], errorBag: 'certificate');
        $this->post(route('building-certificates.store'), ['building_id' => $lab->id, 'kind' => 'eicr', 'issued_on' => '2026-03-01', 'outcome' => 'unsatisfactory', 'notes' => 'C2: no RCD on the lab sockets'])
            ->assertSessionHas('status', 'Electrical installation (EICR) recorded as unsatisfactory. Get the work done and record the new certificate.');
        $this->post(route('building-certificates.store'), ['building_id' => $lab->id, 'kind' => 'epc', 'issued_on' => '2020-06-01', 'expires_on' => '2020-05-01', 'outcome' => 'satisfactory'])
            ->assertSessionHasErrors(['expires_on' => 'It must expire after it was issued.'], errorBag: 'certificate');
        $this->post(route('building-certificates.store'), ['building_id' => $lab->id, 'kind' => 'fire_alarm', 'issued_on' => '2026-05-01', 'outcome' => 'satisfactory']);

        $gas = BuildingCertificate::where('kind', 'gas_safety')->sole();
        $this->assertSame('expiring', $gas->status());
        $this->assertSame('expired', BuildingCertificate::where('kind', 'fire_alarm')->sole()->status());
        $this->get(route('building-certificates.index'))->assertSee('Unsatisfactory')->assertSee('Expired 1 Nov 2026')->assertSee('Expires 20 Jan 2027');

        // The EICR is redone after the remedial work: the new one is in force.
        $this->post(route('building-certificates.store'), ['building_id' => $lab->id, 'kind' => 'eicr', 'issued_on' => '2026-04-10', 'outcome' => 'satisfactory']);
        $this->assertCount(3, BuildingCertificate::current());
        $this->assertSame('ok', BuildingCertificate::current()->firstWhere('kind', 'eicr')->status());
        $old = BuildingCertificate::where('kind', 'eicr')->oldest('issued_on')->first();
        $this->get(route('building-certificates.show', $old))->assertSee('Superseded')->assertSee('10 Apr 2026');
        $this->get(route('building-certificates.index'))->assertDontSee('pill-fail">Unsatisfactory', false);

        $this->delete(route('building-certificates.destroy', $old))->assertSessionHas('status', 'Certificate removed.');
        $this->assertSame(1, BuildingCertificate::where('kind', 'eicr')->count());
    }

    public function test_everyone_can_see_certificates_but_only_editors_record_them(): void
    {
        $building = Building::factory()->create();
        $certificate = BuildingCertificate::create(['building_id' => $building->id, 'kind' => 'epc', 'issued_on' => today(), 'expires_on' => today()->addYears(10)]);

        $this->actingAs(User::factory()->create());
        $this->get(route('building-certificates.show', $certificate))->assertOk()->assertDontSee('Record the renewal');
        $this->post(route('building-certificates.store'), ['building_id' => $building->id, 'kind' => 'epc', 'issued_on' => today()->toDateString(), 'outcome' => 'satisfactory'])->assertForbidden();
        $this->delete(route('building-certificates.destroy', $certificate))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('building-certificates.index'))->assertForbidden();
    }
}
