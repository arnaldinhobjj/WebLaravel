<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\EmergencyLight;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmergencyLightingTest extends TestCase
{
    use RefreshDatabase;

    public function test_lights_are_tested_in_rounds_and_one_by_one(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create());
        $hq = Building::factory()->create(['name' => 'HQ']);
        $depot = Building::factory()->create(['name' => 'Depot']);

        $this->post(route('emergency-lighting.store'), ['reference' => 'el-01', 'kind' => 'non_maintained', 'building_id' => $hq->id, 'location' => 'Stair 1'])
            ->assertSessionHas('status', 'Added EL-01. Give it a flick test to start its record.');
        $this->post(route('emergency-lighting.store'), ['reference' => 'EL-01', 'kind' => 'exit_sign', 'location' => 'X'])
            ->assertSessionHasErrors(['reference' => 'There is already a light with that reference.'], errorBag: 'light');
        $stair = EmergencyLight::sole();
        $exit = EmergencyLight::create(['reference' => 'EL-02', 'kind' => 'exit_sign', 'building_id' => $hq->id, 'location' => 'Front door']);
        $yard = EmergencyLight::create(['reference' => 'EL-03', 'kind' => 'maintained', 'building_id' => $depot->id, 'location' => 'Yard door']);
        $this->assertSame('never', $stair->status());

        // A round in HQ: one failed, which needs a note, and lights elsewhere can't be ticked.
        $round = ['building_id' => $hq->id, 'tested_on' => '2026-12-10', 'kind' => 'monthly'];
        $this->post(route('emergency-lighting.rounds.store'), $round + ['failed' => [$exit->id]])
            ->assertSessionHasErrors(['notes' => 'Say what was wrong with the lights that failed.'], errorBag: 'round');
        $this->post(route('emergency-lighting.rounds.store'), $round + ['failed' => [$yard->id], 'notes' => 'Dim'])
            ->assertSessionHasErrors(['failed' => 'Only tick lights that were in this round.'], errorBag: 'round');
        $this->post(route('emergency-lighting.rounds.store'), $round + ['failed' => [$exit->id], 'notes' => 'Battery flat'])
            ->assertSessionHas('status', 'Recorded 2 lights tested: 1 failed. Get it repaired and test again.');

        $this->assertSame('ok', $stair->refresh()->status());
        $this->assertSame('failed', $exit->refresh()->status());
        $this->assertSame('never', $yard->refresh()->status());
        $this->get(route('emergency-lighting.index'))->assertSeeInOrder(['EL-02', 'Failed 10 Dec', 'EL-03', 'Not tested yet'])->assertDontSee('In date · next');
        $this->get(route('emergency-lighting.show', $exit))->assertSee('This light failed its last test: Battery flat.');

        // Fixed and retested; a month on the monthly test is due, and a year on the annual one is overdue too.
        $this->post(route('emergency-lighting.tests.store', $exit), ['tested_on' => '2026-12-10', 'kind' => 'monthly', 'result' => 'fail'])
            ->assertSessionHasErrors(['notes' => 'Say what was wrong.'], errorBag: 'test');
        $this->post(route('emergency-lighting.tests.store', $exit), ['tested_on' => '2026-12-10', 'kind' => 'monthly', 'result' => 'pass'])
            ->assertSessionHas('status', 'Test recorded. Next test due 10 Jan 2027.');
        $this->travelTo('2027-01-05 09:00:00');
        $this->assertSame('due', $exit->refresh()->status());
        $this->post(route('emergency-lighting.tests.store', $exit), ['tested_on' => '2027-01-05', 'kind' => 'annual', 'result' => 'pass']);
        $this->assertSame('2027-02-05', $exit->refresh()->monthlyDueOn()->toDateString());
        $this->assertSame('2028-01-05', $exit->annualDueOn()->toDateString());
        // Monthly tests kept up, but the annual test (a year after it was added) is late.
        $this->travelTo('2027-12-11 09:00:00');
        $stair->tests()->create(['tested_on' => '2027-12-11', 'kind' => 'monthly', 'result' => 'pass']);
        $this->assertSame('overdue', $stair->refresh()->status());
        $this->assertSame('annual', $stair->nextTestKind());
        $this->get(route('emergency-lighting.index'))->assertSee('Annual test overdue since 10 Dec 2027');
    }

    public function test_only_fire_safety_editors_record_tests(): void
    {
        $light = EmergencyLight::create(['reference' => 'EL-01', 'kind' => 'exit_sign', 'location' => 'Front door']);
        $viewer = User::factory()->withPermissions('fire_safety.view')->create();

        $this->actingAs($viewer)->get(route('emergency-lighting.show', $light))->assertOk()->assertDontSee('Record a test');
        $this->post(route('emergency-lighting.tests.store', $light), ['tested_on' => today()->toDateString(), 'kind' => 'monthly', 'result' => 'pass'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('emergency-lighting.index'))->assertForbidden();
    }

    public function test_a_failed_annual_test_stands_until_an_annual_retest_passes(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create());
        $light = EmergencyLight::create(['reference' => 'EL-03', 'kind' => 'maintained', 'location' => 'Canteen']);

        $this->post(route('emergency-lighting.tests.store', $light), ['tested_on' => '2026-12-01', 'kind' => 'annual', 'result' => 'fail', 'notes' => 'Went out after 40 minutes']);
        $this->post(route('emergency-lighting.tests.store', $light), ['tested_on' => '2026-12-10', 'kind' => 'monthly', 'result' => 'pass'])
            ->assertSessionHas('status', 'Test recorded, but the failed annual 3-hour test still stands. Once it’s repaired, do the 3-hour test again.');
        $this->assertSame(['failed', 'annual'], [$light->refresh()->status(), $light->nextTestKind()]);
        $this->get(route('emergency-lighting.show', $light))->assertSee('This light failed its annual 3-hour test: Went out after 40 minutes.')->assertSee('Failed annual test 1 Dec');

        $this->post(route('emergency-lighting.tests.store', $light), ['tested_on' => '2026-12-10', 'kind' => 'annual', 'result' => 'pass'])
            ->assertSessionHas('status', 'Test recorded. Next test due 10 Jan 2027.');
        $this->assertSame('ok', $light->refresh()->status());
    }
}
