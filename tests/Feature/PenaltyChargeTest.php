<?php

namespace Tests\Feature;

use App\Models\PenaltyCharge;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenaltyChargeTest extends TestCase
{
    use RefreshDatabase;

    public function test_charges_are_recorded_the_driver_is_told_and_they_are_paid(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $fleet = User::factory()->withPermissions('penalty_charges.view', 'penalty_charges.create', 'penalty_charges.edit')->create(['name' => 'Derek Lamar']);
        $driver = User::factory()->create(['name' => 'Sam Okafor']);
        $van = Vehicle::factory()->create(['registration' => 'FV21ABC', 'make_model' => 'Ford Transit']);
        $charge = [
            'vehicle_id' => $van->id, 'kind' => 'council', 'issuer' => 'Oxford City Council', 'reference' => 'OX1234567', 'issued_on' => '2026-12-04',
            'offence' => 'Parked in a loading bay', 'location' => 'George Street', 'amount' => '70', 'discounted' => '35.00', 'discount_until' => '2026-12-12',
            'due_on' => '2027-01-01', 'driver_id' => $driver->id, 'status' => 'open',
        ];

        $this->actingAs($fleet)->post(route('penalty-charges.store'), [...$charge, 'vehicle_id' => '', 'registration' => ''])
            ->assertSessionHasErrors(['registration' => 'Pick the vehicle or type the registration on the notice.']);
        $this->post(route('penalty-charges.store'), [...$charge, 'discounted' => '80'])->assertSessionHasErrors(['discounted' => 'The discounted amount has to be less than the full amount.']);
        $this->post(route('penalty-charges.store'), [...$charge, 'amount' => '70.555'])->assertSessionHasErrors(['amount' => 'Give the amount in pounds, e.g. 70 or 70.00.']);
        $this->post(route('penalty-charges.store'), $charge)->assertSessionHas('status', 'Recorded OX1234567 for FV21ABC.');
        $this->post(route('penalty-charges.store'), [...$charge, 'vehicle_id' => '', 'registration' => 'ab12 cde', 'kind' => 'private', 'issuer' => 'ParkRight Ltd', 'reference' => 'PR-88', 'issued_on' => '2026-11-20', 'amount' => '100', 'discounted' => '', 'discount_until' => '', 'due_on' => '2026-12-01', 'driver_id' => ''])->assertSessionHas('status');

        $this->assertSame(['Penalty charge for FV21ABC — Parked in a loading bay, 4 Dec 2026 at George Street. You were down as driving.'], $driver->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        $this->get(route('penalty-charges.index'))->assertOk()
            ->assertSeeInOrder(['To pay', '2 · £135.00', 'Discount ends within 3 days', '1'])
            ->assertSeeInOrder(['4 Dec 2026', 'OX1234567', 'FV21ABC', 'Parked in a loading bay', 'Council penalty charge notice', 'Oxford City Council', 'Sam Okafor', '£35.00', 'discount until 12 Dec'])
            ->assertSeeInOrder(['AB12CDE', 'Private parking charge', '£100.00', 'due 1 Dec']);

        $this->actingAs($driver)->get(route('penalty-charges.index'))->assertOk()->assertSee('OX1234567')->assertDontSee('PR-88')->assertDontSee('Record a charge');

        $this->travelTo('2026-12-13 09:00:00');
        $this->actingAs($fleet)->get(route('penalty-charges.index'))->assertSeeInOrder(['2 · £170.00', 'Discount ends within 3 days', '0']);
        $council = PenaltyCharge::where('reference', 'OX1234567')->sole();
        $this->put(route('penalty-charges.update', $council), [...$charge, 'status' => 'paid'])->assertSessionHasErrors(['paid_on' => 'Say when it was paid.', 'paid' => 'Say how much was paid.']);
        $this->put(route('penalty-charges.update', $council), [...$charge, 'status' => 'paid', 'paid_on' => '2026-12-13', 'paid' => '70', 'recharged' => 1])->assertSessionHas('status', 'Saved.');
        $this->assertCount(1, $driver->fresh()->notifications);
        $this->get(route('penalty-charges.index', ['tab' => 'paid']))->assertOk()->assertSeeInOrder(['Sam Okafor', 'Recharged to driver', '£70.00', 'paid 13 Dec', 'Paid']);
        $this->get(route('penalty-charges.index'))->assertSeeInOrder(['Paid this year', '£70.00']);
    }

    public function test_the_vehicle_page_lists_its_charges_to_people_who_may_see_them(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => ['fleet.view', 'penalty_charges.view']]);
        $van = Vehicle::factory()->create(['registration' => 'FV21ABC', 'make_model' => 'Ford Transit']);
        $car = Vehicle::factory()->create(['registration' => 'FV70CAR', 'make_model' => 'Skoda Octavia']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $charge = ['kind' => 'council', 'issuer' => 'Bath Council', 'amount_cents' => 7000, 'status' => 'open'];
        PenaltyCharge::create([...$charge, 'vehicle_id' => $van->id, 'registration' => 'FV21ABC', 'reference' => 'BA1', 'issued_on' => '2026-12-01', 'offence' => 'Bus lane', 'driver_id' => $sam->id, 'discounted_cents' => 3500, 'discount_until' => '2026-12-12']);
        PenaltyCharge::create([...$charge, 'vehicle_id' => $van->id, 'registration' => 'FV21ABC', 'reference' => 'BA2', 'issued_on' => '2026-11-01', 'offence' => 'Loading bay', 'driver_id' => $tom->id, 'status' => 'paid', 'paid_on' => '2026-11-10', 'paid_cents' => 7000]);
        PenaltyCharge::create([...$charge, 'vehicle_id' => $car->id, 'registration' => 'FV70CAR', 'reference' => 'BA3', 'issued_on' => '2026-12-02', 'offence' => 'Yellow line', 'driver_id' => $sam->id]);

        $fleet = User::factory()->withPermissions('penalty_charges.create')->create();
        $this->actingAs($fleet)->get(route('fleet.show', $van))->assertOk()
            ->assertSeeInOrder(['Penalty charges', '1 open', '1 Dec 2026', 'Bus lane', 'Sam Okafor', '£35.00', 'discount until 12 Dec', 'To pay', '1 Nov 2026', 'Loading bay', 'Tom Achebe', '£70.00', 'paid 10 Nov', 'Paid'])
            ->assertDontSee('Yellow line');
        $this->get(route('penalty-charges.index', ['tab' => 'all', 'vehicle' => $van->id]))->assertOk()
            ->assertSee('Charges for FV21ABC only.')->assertSee('Bus lane')->assertSee('Loading bay')->assertDontSee('Yellow line')
            ->assertSeeInOrder(['To pay', '1 · £35.00', 'Paid this year', '£70.00']);
        $this->get(route('penalty-charges.index'))->assertSeeInOrder(['To pay', '2 · £105.00']);

        // Drivers see only the charges from when they were driving.
        $this->actingAs($sam)->get(route('fleet.show', $van))->assertOk()->assertSee('Bus lane')->assertDontSee('Loading bay');
        Tag::everyone()->update(['permissions' => ['fleet.view']]);
        $this->actingAs($tom)->get(route('fleet.show', $van))->assertOk()->assertDontSee('Penalty charges')->assertDontSee('Loading bay');

        // Someone who can't open the fleet pages can't use the filter to read a registration.
        Tag::everyone()->update(['permissions' => ['penalty_charges.view']]);
        $this->actingAs($sam->fresh())->get(route('penalty-charges.index', ['tab' => 'all', 'vehicle' => $car->id]))->assertOk()
            ->assertDontSee('Charges for FV70CAR only.')->assertSee('Bus lane')->assertSee('Yellow line');
    }

    public function test_only_fleet_records_and_edits_charges(): void
    {
        Tag::everyone()->update(['permissions' => ['penalty_charges.view']]);
        $charge = PenaltyCharge::create(['registration' => 'FV21ABC', 'kind' => 'council', 'issuer' => 'Council', 'reference' => 'PCN-HIDDEN-REF', 'issued_on' => today(), 'offence' => 'Parking', 'amount_cents' => 7000, 'status' => 'open']);

        $this->actingAs(User::factory()->create())->get(route('penalty-charges.index'))->assertOk()->assertDontSee('PCN-HIDDEN-REF');
        $this->get(route('penalty-charges.create'))->assertForbidden();
        $this->get(route('penalty-charges.edit', $charge))->assertForbidden();
        $this->put(route('penalty-charges.update', $charge), ['status' => 'cancelled'])->assertForbidden();
    }
}
