<?php

namespace Tests\Feature;

use App\Models\PatAppliance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatTest extends TestCase
{
    use RefreshDatabase;

    public function test_appliances_are_tested_and_flagged_when_failed_or_due(): void
    {
        $this->travelTo('2026-12-09 09:00:00');
        $electrician = User::factory()->withPermissions('pat.view', 'pat.test', 'pat.edit')->create();

        $this->actingAs($electrician)->post(route('pat.store'), ['asset_code' => 'pat-0101', 'description' => 'Kettle', 'location' => 'Canteen', 'retest_months' => 12])
            ->assertSessionHas('status', 'Added PAT-0101. Record its first test below.');
        $this->post(route('pat.store'), ['asset_code' => 'PAT-0101', 'description' => 'Toaster', 'retest_months' => 12])->assertSessionHasErrors(['asset_code' => 'There is already an appliance with that code.'], errorBag: 'appliance');
        $this->post(route('pat.store'), ['asset_code' => 'PAT-0102', 'description' => 'Extension lead', 'retest_months' => 6]);
        $this->post(route('pat.store'), ['asset_code' => 'PAT-0103', 'description' => 'Heater', 'retest_months' => 12]);
        [$kettle, $lead, $heater] = PatAppliance::orderBy('asset_code')->get()->all();

        $this->post(route('pat.tests.store', $kettle), ['tested_on' => '2026-12-01', 'passed' => '1', 'tested_by' => 'Sparks Ltd'])->assertSessionHas('status', 'PAT-0101 passed. Next test due 1 Dec 2027.');
        $this->post(route('pat.tests.store', $lead), ['tested_on' => '2026-06-20', 'passed' => '1', 'tested_by' => 'Sparks Ltd']);
        $this->post(route('pat.tests.store', $heater), ['tested_on' => '2026-12-09', 'passed' => '0', 'tested_by' => 'Sparks Ltd'])->assertSessionHasErrors(['note' => 'Say why it failed.'], errorBag: 'test');
        $this->post(route('pat.tests.store', $heater), ['tested_on' => '2026-12-09', 'passed' => '0', 'tested_by' => 'Sparks Ltd', 'note' => 'Frayed cable'])
            ->assertSessionHas('status', 'PAT-0103 failed. Label it and take it out of use.');

        $this->assertSame(['ok', 'due', 'failed'], [$kettle->fresh()->status(), $lead->fresh()->status(), $heater->fresh()->status()]);
        $this->get(route('pat.index'))->assertOk()->assertSeeInOrder(['PAT-0103', 'Failed', 'PAT-0102', 'Due 20 Dec 2026'])->assertDontSee('PAT-0101');

        $this->post(route('pat.retire', $heater))->assertSessionHas('status', 'PAT-0103 retired.');
        $this->post(route('pat.tests.store', $heater), ['tested_on' => '2026-12-09', 'passed' => '1', 'tested_by' => 'Sparks Ltd'])->assertStatus(422);
        $this->get(route('pat.index', ['tab' => 'retired']))->assertSee('PAT-0103')->assertDontSee('PAT-0102');

        $viewer = User::factory()->withPermissions('pat.view')->create();
        $this->actingAs($viewer)->get(route('pat.show', $kettle))->assertOk()->assertSee('OK until 1 Dec 2027')->assertDontSee('Record a test');
        $this->post(route('pat.tests.store', $kettle), ['tested_on' => '2026-12-09', 'passed' => '1', 'tested_by' => 'Me'])->assertForbidden();
    }
}
