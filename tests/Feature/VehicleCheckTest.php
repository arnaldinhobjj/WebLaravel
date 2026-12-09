<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleCheckTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function allOk(): array
    {
        return array_fill_keys(array_keys(VehicleCheck::ITEMS), 'ok');
    }

    public function test_a_driver_checks_a_vehicle_and_defects_reach_the_fleet_managers(): void
    {
        $driver = User::factory()->withPermissions('fleet.view', 'fleet.check')->create(['name' => 'Tom Achebe']);
        $manager = User::factory()->withPermissions('fleet.view', 'fleet.edit')->create();
        $van = Vehicle::factory()->create(['registration' => 'FV21ABC']);

        $this->actingAs($driver)->get(route('fleet.checks.create', $van))->assertOk()->assertSee('Dashboard warning lights');
        $this->post(route('fleet.checks.store', $van), ['items' => ['tyres' => 'ok'], 'safe_to_drive' => '1'])
            ->assertSessionHasErrors(['items' => 'Check every item: lights and indicators, mirrors and glass, wipers and screenwash, brakes, oil, coolant and fuel leaks, dashboard warning lights, seatbelts, horn, bodywork, doors and load secure.']);
        $this->post(route('fleet.checks.store', $van), ['items' => $this->allOk(), 'safe_to_drive' => '0'])
            ->assertSessionHasErrors(['safe_to_drive' => 'Mark the item that makes it unsafe as a defect.']);

        $this->post(route('fleet.checks.store', $van), ['items' => $this->allOk(), 'safe_to_drive' => '1'])->assertSessionHas('status', 'Recorded the check. Safe to drive.');
        $this->assertCount(0, $manager->notifications);

        $this->post(route('fleet.checks.store', $van), ['items' => ['lights' => 'defect'] + $this->allOk(), 'safe_to_drive' => '1'])->assertSessionHasErrors(['note' => 'Describe the defect.']);
        $this->post(route('fleet.checks.store', $van), ['items' => ['lights' => 'defect', 'brakes' => 'defect'] + $this->allOk(), 'note' => 'Brake light out, pedal spongy', 'safe_to_drive' => '0'])
            ->assertSessionHas('status', 'Recorded the check. FV21ABC is now off the road, and the fleet managers have been told.');

        $this->assertSame('off_road', $van->fresh()->status);
        $notification = $manager->notifications()->sole();
        $this->assertSame('Off the road: FV21ABC', $notification->data['title']);
        $this->assertSame('Lights and indicators, Brakes · Brake light out, pedal spongy · Tom Achebe', $notification->data['detail']);
        $this->assertCount(0, $driver->notifications);

        $this->get(route('fleet.show', $van))->assertOk()->assertSeeInOrder(['Not safe to drive', 'Lights and indicators, Brakes', 'All OK'])->assertDontSee('Walkaround check</a>', false);
        $this->post(route('fleet.checks.store', $van), ['items' => $this->allOk(), 'safe_to_drive' => '1'])->assertStatus(422);
    }

    public function test_checking_needs_the_check_permission(): void
    {
        $van = Vehicle::factory()->create();
        $this->actingAs(User::factory()->withPermissions('fleet.view')->create())->get(route('fleet.checks.create', $van))->assertForbidden();
        $this->post(route('fleet.checks.store', $van), ['items' => $this->allOk(), 'safe_to_drive' => '1'])->assertForbidden();
    }
}
