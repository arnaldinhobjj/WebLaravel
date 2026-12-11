<?php

namespace Tests\Feature;

use App\Models\ParkingPermit;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParkingPermitTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_are_issued_searched_by_registration_and_revoked(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $guard = User::factory()->withPermissions('parking.view', 'parking.create', 'parking.edit')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($guard)->post(route('parking.store'), ['registration' => 'ab12 cde', 'user_id' => $tom->id, 'car_park' => 'main', 'valid_from' => '2026-12-01', 'valid_until' => '2027-11-30'])
            ->assertSessionHas('status', 'Issued a permit for AB12CDE.');
        $this->post(route('parking.store'), ['registration' => 'AB12-CDE', 'holder_name' => 'Someone', 'car_park' => 'visitor', 'valid_from' => '2027-01-01', 'valid_until' => '2027-01-02'])
            ->assertSessionHasErrors(['registration' => 'AB12CDE already has a permit until 30 Nov 2027.']);
        $this->post(route('parking.store'), ['registration' => 'XY99 ZZZ', 'car_park' => 'visitor', 'valid_from' => '2026-12-07', 'valid_until' => '2026-12-08'])
            ->assertSessionHasErrors(['user_id' => 'Choose a person, or type the name of a visitor or contractor.']);
        $this->post(route('parking.store'), ['registration' => 'XY99 ZZZ', 'holder_name' => 'Jo Banks, Apex Lifts', 'car_park' => 'visitor', 'valid_from' => '2026-12-01', 'valid_until' => '2026-12-05'])->assertSessionHasNoErrors();

        $this->get(route('parking.index', ['q' => 'ab12 c']))->assertSee('AB12CDE')->assertSee('Tom Achebe')->assertDontSee('Jo Banks');
        $this->get(route('parking.index', ['tab' => 'expired']))->assertSee('XY99ZZZ')->assertSee('Jo Banks, Apex Lifts')->assertSee('Expired 5 Dec 2026');

        $permit = ParkingPermit::where('registration', 'AB12CDE')->sole();
        $this->post(route('parking.revoke', $permit), ['revoke_reason' => ''])->assertSessionHasErrors('revoke_reason');
        $this->post(route('parking.revoke', $permit), ['revoke_reason' => 'Car sold'])->assertSessionHas('status', 'Revoked the permit for AB12CDE.');
        $this->get(route('parking.index', ['tab' => 'revoked']))->assertSee('AB12CDE')->assertSee('Car sold');
        $this->put(route('parking.update', $permit), ['registration' => 'AB12CDE', 'user_id' => $tom->id, 'car_park' => 'main', 'valid_from' => '2026-12-01', 'valid_until' => '2027-11-30'])->assertForbidden();
        $this->post(route('parking.store'), ['registration' => 'AB12CDE', 'holder_name' => 'New owner', 'car_park' => 'main', 'valid_from' => '2026-12-07', 'valid_until' => '2027-12-07'])->assertSessionHasNoErrors();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($tom)->get(route('parking.index'))->assertForbidden();
    }

    public function test_a_permit_that_shares_only_its_first_day_with_another_overlaps(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $guard = User::factory()->withPermissions('parking.view', 'parking.create')->create();

        $this->actingAs($guard)->post(route('parking.store'), ['registration' => 'AB12CDE', 'holder_name' => 'Jo Banks', 'car_park' => 'visitor', 'valid_from' => '2026-12-10', 'valid_until' => '2026-12-20'])
            ->assertSessionHasNoErrors();
        $this->post(route('parking.store'), ['registration' => 'AB12CDE', 'holder_name' => 'Jo Banks', 'car_park' => 'visitor', 'valid_from' => '2026-12-08', 'valid_until' => '2026-12-10'])
            ->assertSessionHasErrors(['registration' => 'AB12CDE already has a permit until 20 Dec 2026.']);
    }
}
