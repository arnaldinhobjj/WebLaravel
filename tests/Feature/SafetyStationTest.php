<?php

namespace Tests\Feature;

use App\Models\SafetyStation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafetyStationTest extends TestCase
{
    use RefreshDatabase;

    public function test_plumbed_eyewashes_are_flushed_weekly_and_spill_kits_checked_monthly(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('safety_stations.view', 'safety_stations.check', 'safety_stations.edit')->create());

        $this->post(route('safety-stations.store'), ['reference' => 'ew-01', 'kind' => 'eyewash_plumbed', 'location' => 'Forklift bay'])
            ->assertSessionHas('status', 'Added EW-01. Check it to start its record.');
        $eyewash = SafetyStation::sole();
        $this->assertSame(['flows', 'covers', 'access', 'sign'], array_keys($eyewash->checkList()));
        $this->post(route('safety-stations.checks.store', $eyewash), ['checked_on' => '2026-12-10', 'ok' => array_keys($eyewash->checkList())])
            ->assertSessionHas('status', 'Check recorded. Next by 17 Dec 2026.');
        $this->post(route('safety-stations.checks.store', $eyewash), ['checked_on' => '2026-12-10', 'ok' => ['stocked']])
            ->assertSessionHasErrors('ok.0', errorBag: 'check');

        $this->post(route('safety-stations.store'), ['reference' => 'SK-01', 'kind' => 'spill_chemical', 'location' => 'Chemical store', 'expires_on' => '2026-12-31']);
        $kit = SafetyStation::where('reference', 'SK-01')->sole();
        $this->post(route('safety-stations.checks.store', $kit), ['checked_on' => '2026-12-10', 'ok' => ['seal', 'ppe', 'access', 'sign']])
            ->assertSessionHasErrors(['notes' => 'Say what is wrong with it.'], errorBag: 'check');
        $this->post(route('safety-stations.checks.store', $kit), ['checked_on' => '2026-12-10', 'ok' => ['seal', 'ppe', 'access', 'sign'], 'notes' => 'Two pads used, not replaced'])
            ->assertSessionHas('status', 'SK-01 failed its check. Put it right today, or point people to the nearest other one until it is.');
        $this->post(route('safety-stations.checks.store', $kit), ['checked_on' => '2026-12-10', 'ok' => array_keys($kit->checkList())])
            ->assertSessionHas('status', 'Check recorded. Next by 10 Jan 2027.');
        $this->assertSame('expiring', $kit->refresh()->status());

        $this->travelTo('2026-12-18 09:00:00');
        $this->assertSame('overdue', $eyewash->refresh()->status());
        $this->get(route('safety-stations.index'))->assertSee('Flush overdue since 17 Dec')->assertSee('Contents expire 31 Dec 2026');
        $this->get(route('safety-stations.index', ['kind' => 'spill']))->assertSee('Chemical store')->assertDontSee('Forklift bay');

        $this->travelTo('2027-01-02 09:00:00');
        $this->assertSame('expired', $kit->refresh()->status());
        $this->post(route('safety-stations.checks.store', $kit), ['checked_on' => '2027-01-02', 'ok' => array_keys($kit->checkList()), 'expires_on' => '2029-01-01'])
            ->assertSessionHas('status', 'Check recorded. Next by 2 Feb 2027.');
        $this->assertSame('ok', $kit->refresh()->status());
    }

    public function test_checkers_cannot_change_the_register_and_viewers_cannot_check(): void
    {
        $station = SafetyStation::create(['reference' => 'EW-01', 'kind' => 'eyewash_bottles', 'location' => 'Workshop']);

        $this->actingAs(User::factory()->withPermissions('safety_stations.view', 'safety_stations.check')->create());
        $this->get(route('safety-stations.show', $station))->assertOk()->assertSee('Record a check')->assertDontSee('Details');
        $this->put(route('safety-stations.update', $station), ['reference' => 'EW-02', 'kind' => 'eyewash_bottles', 'location' => 'Workshop'])->assertForbidden();

        $this->actingAs(User::factory()->withPermissions('safety_stations.view')->create());
        $this->get(route('safety-stations.index'))->assertOk()->assertSee('EW-01')->assertSee('Not checked yet');
        $this->post(route('safety-stations.checks.store', $station), ['checked_on' => today()->toDateString(), 'ok' => array_keys($station->checkList())])->assertForbidden();
    }

    public function test_a_check_with_nothing_ticked_stays_unticked_after_a_failed_save(): void
    {
        $station = SafetyStation::create(['reference' => 'SK-01', 'kind' => 'spill_general', 'location' => 'Yard']);
        $this->actingAs(User::factory()->withPermissions('safety_stations.view', 'safety_stations.check')->create());
        $first = array_key_first($station->checkList());
        $this->get(route('safety-stations.show', $station))->assertSee('value="'.$first.'" checked', false);

        $page = $this->from(route('safety-stations.show', $station))->followingRedirects()->post(route('safety-stations.checks.store', $station), ['checked_on' => today()->toDateString()])
            ->assertSee('Say what is wrong with it.');
        foreach (array_keys($station->checkList()) as $check) {
            $page->assertSee('value="'.$check.'"', false)->assertDontSee('value="'.$check.'" checked', false);
        }
    }
}
