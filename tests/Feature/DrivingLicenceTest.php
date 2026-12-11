<?php

namespace Tests\Feature;

use App\Models\DrivingLicenceCheck;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleBooking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DrivingLicenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_pool_drivers_need_checks_and_points_bring_the_next_one_forward(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $vehicle = Vehicle::factory()->create();
        VehicleBooking::create(['vehicle_id' => $vehicle->id, 'user_id' => $tom->id, 'starts_at' => '2026-12-14 09:00', 'ends_at' => '2026-12-14 17:00', 'purpose' => 'Site visit']);
        User::factory()->create(['name' => 'Never Drives']);

        $this->actingAs(User::factory()->withPermissions('driving_licences.view', 'driving_licences.edit')->create());
        $this->get(route('driving-licences.index'))->assertOk()->assertSeeInOrder(['Tom Achebe', 'No check on file'])->assertDontSee('Never Drives</a>', false);

        $this->post(route('driving-licences.store', $tom), ['checked_on' => '2026-12-10', 'result' => 'invalid', 'categories' => 'b', 'points' => 0])
            ->assertSessionHasErrors(['notes' => 'Say why they can’t drive, e.g. disqualified until a date.'], errorBag: 'check');
        $this->post(route('driving-licences.store', $tom), ['checked_on' => '2026-12-10', 'result' => 'valid', 'categories' => 'b, be', 'points' => 6, 'licence_expires_on' => '2030-05-01'])
            ->assertSessionHas('status', 'Check recorded. Next one due 10 Mar 2027, sooner because of their points.');
        $check = DrivingLicenceCheck::sole();
        $this->assertSame('B, BE', $check->categories);
        $this->assertSame('ok', $check->status());

        $this->travelTo('2027-03-11 10:00:00');
        $this->assertSame('overdue', $check->status());
        $this->post(route('driving-licences.store', $tom), ['checked_on' => '2027-03-11', 'result' => 'valid', 'categories' => 'B', 'points' => 0, 'licence_expires_on' => '2027-01-31'])
            ->assertSessionHasErrors(['licence_expires_on' => 'A photocard that has run out isn’t valid: record the check as not valid instead.'], errorBag: 'check');
        $this->post(route('driving-licences.store', $tom), ['checked_on' => '2027-03-11', 'result' => 'invalid', 'categories' => 'B', 'points' => 12, 'licence_expires_on' => '2027-01-31', 'notes' => 'Disqualified until 11 Sep 2027'])
            ->assertSessionHas('status', 'Tom Achebe must not drive for work until a check shows a valid licence.');
        $this->assertSame('2027-01-31', DrivingLicenceCheck::latest('id')->first()->licence_expires_on->toDateString());
        $this->get(route('driving-licences.index'))->assertOk()->assertSeeInOrder(['Tom Achebe', 'Must not drive']);
    }

    public function test_licence_checks_are_only_for_fleet_managers(): void
    {
        $tom = User::factory()->create();
        $this->actingAs($tom)->get(route('driving-licences.show', $tom))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('driving_licences.view')->create())
            ->post(route('driving-licences.store', $tom), ['checked_on' => '2026-12-01', 'result' => 'valid', 'categories' => 'B', 'points' => 0])
            ->assertForbidden();
        $this->assertSame(0, DrivingLicenceCheck::count());
    }
}
