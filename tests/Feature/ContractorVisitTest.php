<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\ContractorVisit;
use App\Models\SiteInduction;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\Tag;
use App\Models\User;
use App\Support\ContractorDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractorVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_contractors_are_signed_in_once_checked_and_signed_out(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $reception = User::factory()->withPermissions('contractors.view', 'contractors.create')->create(['name' => 'Alex Morgan']);
        $host = User::factory()->create(['name' => 'Sam Okafor']);
        $supplier = Supplier::factory()->create(['name' => 'Northgate Heating']);
        $plant = Building::factory()->create(['name' => 'Power house']);
        SiteInduction::create(['contractor_name' => 'Jo Price', 'company' => 'Northgate Heating', 'inducted_on' => '2026-06-01', 'expires_on' => '2027-06-01']);
        SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'public_liability', 'expires_on' => '2027-03-31']);
        $lapsed = Supplier::factory()->create(['name' => 'Lapsed Roofing']);
        SupplierCertificate::create(['supplier_id' => $lapsed->id, 'type' => 'public_liability', 'expires_on' => '2026-12-09']);
        SupplierCertificate::create(['supplier_id' => $lapsed->id, 'type' => 'employers_liability', 'expires_on' => '2027-12-09']);
        $visit = ['supplier_id' => $supplier->id, 'contact_name' => 'jo price', 'headcount' => 3, 'work' => 'Servicing the boilers', 'building_id' => $plant->id, 'location' => 'Plant room', 'host_id' => $host->id, 'expected_out_at' => '2026-12-10 16:00'];

        $this->actingAs($reception)->post(route('contractors.store'), $visit)
            ->assertSessionHasErrors(['rams_checked' => 'Check their risk assessment and method statement before they start.'])->assertSessionDoesntHaveErrors(['inducted', 'insurance_seen']);
        $this->post(route('contractors.store'), [...$visit, 'supplier_id' => $lapsed->id, 'rams_checked' => 1])
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Lapsed Roofing, so see their certificate first.']);
        // The supplier's insurance doesn't cover a different company typed in, such as a subcontractor.
        $this->post(route('contractors.store'), [...$visit, 'company' => 'Cowboy Roofing', 'rams_checked' => 1, 'inducted' => 1])
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Cowboy Roofing, so see their certificate first.']);
        $this->post(route('contractors.store'), [...$visit, 'contact_name' => 'Lee Ward', 'rams_checked' => 1])
            ->assertSessionHasErrors(['inducted' => 'There’s no in-date site induction on record for Lee Ward, so induct them first.']);
        $this->post(route('contractors.store'), [...$visit, 'supplier_id' => '', 'rams_checked' => 1])->assertSessionHasErrors(['company' => 'Say which company they’re from, or pick the supplier.']);
        $this->post(route('contractors.store'), [...$visit, 'rams_checked' => 1])->assertSessionHas('status', 'Signed in jo price from Northgate Heating.');
        $sparks = ['company' => 'Bright Sparks Ltd', 'contact_name' => 'Lee Ward', 'headcount' => 1, 'work' => 'Fitting new lights', 'host_id' => $reception->id, 'rams_checked' => 1, 'inducted' => 1];
        $this->post(route('contractors.store'), $sparks)
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Bright Sparks Ltd, so see their certificate first.']);
        $this->post(route('contractors.store'), [...$sparks, 'insurance_seen' => 1])->assertSessionHas('status');
        $this->assertSame([['Northgate Heating', '2027-03-31', false], ['Bright Sparks Ltd', null, true]], ContractorVisit::orderBy('id')->get()->map(fn (ContractorVisit $visit): array => [$visit->company, $visit->insured_until?->toDateString(), $visit->insurance_seen])->all());

        $this->assertSame(['Contractor here: Northgate Heating — jo price and 2 others for Servicing the boilers.'], $host->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->assertCount(0, $reception->notifications);

        $this->travelTo('2026-12-10 17:00:00');
        $this->get(route('contractors.index'))->assertOk()
            ->assertSeeInOrder(['On site now', '4 people', 'Past the time they said they’d leave', '1'])
            ->assertSeeInOrder(['Bright Sparks Ltd', 'Inducted on arrival', 'Insurance seen on arrival', 'Northgate Heating', 'jo price + 2', 'Inducted until 1 Jun 2027', 'Insured until 31 Mar 2027', 'Servicing the boilers', 'Power house, Plant room', 'Sam Okafor', '08:00', 'Due out 16:00']);

        $heating = ContractorVisit::where('company', 'Northgate Heating')->first();
        $this->post(route('contractors.sign-out', $heating))->assertSessionHas('status', 'Signed out jo price from Northgate Heating.');
        $this->post(route('contractors.sign-out', $heating))->assertStatus(409);
        $this->get(route('contractors.index'))->assertSee('1 person')->assertDontSee('Servicing the boilers');
        $this->get(route('contractors.index', ['tab' => 'today']))->assertSeeInOrder(['Servicing the boilers', '08:00', '17:00']);
    }

    public function test_a_contractor_signed_out_meanwhile_keeps_the_time_they_left(): void
    {
        $this->travelTo('2026-12-10 17:00:00');
        $visit = ContractorVisit::create(['company' => 'Acme', 'contact_name' => 'Pat', 'work' => 'Roof', 'signed_in_at' => '2026-12-10 08:00:00', 'rams_checked' => true, 'inducted' => true]);
        $this->actingAs(User::factory()->withPermissions('contractors.view', 'contractors.create')->create());
        $once = false;
        ContractorVisit::retrieved(function (ContractorVisit $retrieved) use (&$once): void {
            if (! $once) {
                $once = true;
                $retrieved->newQuery()->toBase()->where('id', $retrieved->id)->update(['signed_out_at' => '2026-12-10 16:55:00']);
            }
        });

        $this->post(route('contractors.sign-out', $visit))->assertStatus(409);

        $this->assertSame('2026-12-10 16:55:00', $visit->fresh()->signed_out_at->format('Y-m-d H:i:s'));
    }

    public function test_only_reception_signs_in_and_only_editors_correct_records(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('contractors.view')->create();
        $reception = User::factory()->withPermissions('contractors.view', 'contractors.create')->create();
        $editor = User::factory()->withPermissions('contractors.view', 'contractors.edit')->create();
        $visit = ContractorVisit::create(['company' => 'Acme', 'contact_name' => 'Pat', 'work' => 'Roof', 'host_id' => $viewer->id, 'signed_in_at' => now()->subHours(3), 'rams_checked' => true, 'inducted' => true]);
        $fields = ['company' => 'Acme Roofing', 'contact_name' => 'Pat', 'headcount' => 1, 'work' => 'Roof', 'host_id' => $viewer->id];

        $this->actingAs(User::factory()->create())->get(route('contractors.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('contractors.index'))->assertOk()->assertDontSee(route('contractors.create'));
        $this->post(route('contractors.sign-out', $visit))->assertForbidden();
        $this->actingAs($reception)->put(route('contractors.update', $visit), [...$fields, 'signed_in_at' => now()->subHours(3)->format('Y-m-d H:i')])->assertForbidden();

        $this->actingAs($editor)->put(route('contractors.update', $visit), [...$fields, 'signed_in_at' => now()->subHours(3)->format('Y-m-d H:i'), 'signed_out_at' => now()->subHours(4)->format('Y-m-d H:i')])
            ->assertSessionHasErrors(['signed_out_at' => 'They can’t have left before they arrived.']);
        $this->put(route('contractors.update', $visit), [...$fields, 'signed_in_at' => now()->subHours(3)->format('Y-m-d H:i'), 'expected_out_at' => now()->subHour()->format('Y-m-d H:i'), 'signed_out_at' => now()->subHour()->format('Y-m-d H:i')])
            ->assertSessionHas('status', 'Saved.');
        $this->assertSame('Acme Roofing', $visit->fresh()->company);
        $this->assertNotNull($visit->fresh()->signed_out_at);
    }

    public function test_changing_the_supplier_on_a_visit_looks_up_their_insurance_again(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $editor = User::factory()->withPermissions('contractors.view', 'contractors.edit')->create();
        $insured = Supplier::factory()->create(['name' => 'Northgate Heating']);
        $other = Supplier::factory()->create(['name' => 'Southside Gas']);
        SupplierCertificate::create(['supplier_id' => $insured->id, 'type' => 'public_liability', 'expires_on' => '2027-03-31']);
        SupplierCertificate::create(['supplier_id' => $other->id, 'type' => 'public_liability', 'expires_on' => '2027-05-31']);
        $visit = ContractorVisit::create(['supplier_id' => $insured->id, 'company' => 'Northgate Heating', 'contact_name' => 'Jo', 'work' => 'Boilers', 'host_id' => $editor->id, 'signed_in_at' => now()->subHour(), 'rams_checked' => true, 'inducted' => true, 'insured_until' => '2027-03-31']);
        $fields = ['contact_name' => 'Jo', 'headcount' => 1, 'work' => 'Boilers', 'host_id' => $editor->id, 'signed_in_at' => '2026-12-10 07:00'];
        $insurance = fn (): array => [$visit->fresh()->company, $visit->fresh()->insured_until?->toDateString(), $visit->fresh()->insurance_seen];

        // A typed-in company has nothing on record, so someone has to have seen their certificate.
        $this->actingAs($editor)->put(route('contractors.update', $visit), [...$fields, 'company' => 'Cowboy Builders'])
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Cowboy Builders, so see their certificate first.']);
        $this->assertSame(['Northgate Heating', '2027-03-31', false], $insurance());
        $this->put(route('contractors.update', $visit), [...$fields, 'company' => 'Cowboy Builders', 'insurance_seen' => 1])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Cowboy Builders', null, true], $insurance());

        $this->put(route('contractors.update', $visit), [...$fields, 'supplier_id' => $other->id, 'company' => ''])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Southside Gas', '2027-05-31', false], $insurance());

        // Correcting other details keeps what was checked.
        $this->put(route('contractors.update', $visit), [...$fields, 'supplier_id' => $other->id, 'company' => '', 'work' => 'Gas meters'])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Southside Gas', '2027-05-31', false], $insurance());

        // Naming a subcontractor instead loses the supplier's cover.
        $this->put(route('contractors.update', $visit), [...$fields, 'supplier_id' => $other->id, 'company' => 'Southside Subcontracting'])
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Southside Subcontracting, so see their certificate first.']);
        $this->put(route('contractors.update', $visit), [...$fields, 'supplier_id' => $other->id, 'company' => 'Southside Subcontracting', 'insurance_seen' => 1])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Southside Subcontracting', null, true], $insurance());
    }

    public function test_a_subcontractor_is_covered_when_the_supplier_paid_for_subcontractor_cover(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.edit', 'contractors.view', 'contractors.create')->create();
        $supplier = Supplier::factory()->create(['name' => 'Northgate Heating']);
        $host = User::factory()->create();
        $visit = ['supplier_id' => $supplier->id, 'company' => 'Ace Flues', 'contact_name' => 'Kim Lee', 'headcount' => 1, 'work' => 'Flue liner', 'host_id' => $host->id, 'rams_checked' => 1, 'inducted' => 1];

        $this->actingAs($buyer)->post(route('suppliers.certificates.store', $supplier), ['type' => 'public_liability', 'expires_on' => '2027-03-31']);
        $this->post(route('contractors.store'), $visit)
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Ace Flues, so see their certificate first.']);

        // Renewing the policy with the extra cover lets their subcontractor in on it.
        $this->post(route('suppliers.certificates.store', $supplier), ['type' => 'public_liability', 'expires_on' => '2027-03-31', 'covers_subcontractors' => 1])
            ->assertSessionHas('status', 'Renewed Public liability insurance.');
        $this->get(route('suppliers.show', $supplier))->assertSee('covers their subcontractors');
        $this->post(route('contractors.store'), $visit)->assertSessionHasNoErrors();
        $signedIn = ContractorVisit::sole();
        $this->assertSame(['Ace Flues', '2027-03-31', false], [$signedIn->company, $signedIn->insured_until?->toDateString(), $signedIn->insurance_seen]);

        // Only public liability can cover subcontractors, and lapsed cover covers nobody.
        $this->post(route('suppliers.certificates.store', $supplier), ['type' => 'employers_liability', 'expires_on' => '2027-03-31', 'covers_subcontractors' => 1]);
        $this->assertFalse($supplier->certificates()->where('type', 'employers_liability')->value('covers_subcontractors'));
        $this->travelTo('2027-04-01 08:00:00');
        $this->post(route('contractors.store'), [...$visit, 'contact_name' => 'Ray Ng'])
            ->assertSessionHasErrors(['insurance_seen' => 'There’s no in-date public liability insurance on record for Ace Flues, so see their certificate first.']);
    }

    public function test_a_supplier_missing_a_required_certificate_cant_be_signed_in(): void
    {
        $this->travelTo('2026-12-10 08:00:00');
        $manager = User::factory()->withPermissions('contractors.view', 'contractors.create', 'contractors.edit')->create();
        $supplier = Supplier::factory()->create(['name' => 'Northgate Heating']);
        SiteInduction::create(['contractor_name' => 'Jo Price', 'company' => 'Northgate Heating', 'inducted_on' => '2026-06-01', 'expires_on' => '2027-06-01']);
        SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'public_liability', 'expires_on' => '2026-11-03']);
        SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'employers_liability', 'expires_on' => '2027-03-31']);
        $visit = ['supplier_id' => $supplier->id, 'contact_name' => 'Jo Price', 'headcount' => 1, 'work' => 'Boilers', 'host_id' => $manager->id, 'rams_checked' => 1, 'insurance_seen' => 1];

        $this->actingAs($manager)->put(route('contractors.documents'), ['documents' => ['public_liability', 'employers_liability', 'iso_45001', 'made_up']])
            ->assertSessionHasErrors('documents.3');
        $this->put(route('contractors.documents'), ['documents' => ['public_liability', 'iso_45001']])
            ->assertSessionHas('status', 'Contractors from a supplier can only be signed in while these are in date.');
        $this->get(route('contractors.create'))->assertSee('Suppliers need these in date: Public liability insurance, ISO 45001 (health and safety).');

        // Seeing their insurance at reception no longer stands in for a lapsed certificate on record.
        $this->post(route('contractors.store'), $visit)->assertSessionHasErrors([
            'supplier_id' => 'Northgate Heating can’t be signed in until this is sorted: Public liability insurance ran out on 3 Nov 2026; ISO 45001 (health and safety) isn’t on record.',
        ]);
        SupplierCertificate::where('type', 'public_liability')->update(['expires_on' => '2027-03-31']);
        SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'iso_45001', 'expires_on' => '2027-03-31']);
        $this->post(route('contractors.store'), $visit)->assertSessionHasNoErrors();
        // A subcontractor needs the supplier's cover extended to it.
        $this->post(route('contractors.store'), [...$visit, 'company' => 'Cowboy Roofing', 'inducted' => 1])
            ->assertSessionHasErrors(['supplier_id' => 'Cowboy Roofing can’t be signed in until this is sorted: Public liability insurance doesn’t cover subcontractors.']);
        // Contractors not from a supplier are checked at reception as before.
        $this->post(route('contractors.store'), [...$visit, 'supplier_id' => '', 'company' => 'Bright Sparks Ltd', 'contact_name' => 'Lee Ward', 'inducted' => 1])->assertSessionHasNoErrors();

        $this->put(route('contractors.documents'), [])->assertSessionHas('status', 'Contractors are signed in whatever certificates their supplier has.');
        $this->assertSame([], ContractorDocuments::required());
    }
}
