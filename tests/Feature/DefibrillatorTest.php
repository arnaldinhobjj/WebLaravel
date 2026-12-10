<?php

namespace Tests\Feature;

use App\Models\Defibrillator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DefibrillatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_checks_and_expiry_dates_decide_whether_it_is_ready(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('defibrillators.view', 'defibrillators.edit')->create());
        $all = array_keys(Defibrillator::CHECKS);

        $this->post(route('defibrillators.store'), ['reference' => 'aed-01', 'location' => 'Reception', 'pads_expire_on' => '2026-12-31', 'battery_expires_on' => '2029-06-01'])
            ->assertSessionHas('status', 'Added AED-01. Check it to start its record.');
        $defibrillator = Defibrillator::sole();
        $this->assertSame('never', $defibrillator->status());

        $without = array_values(array_diff($all, ['ready']));
        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => '2026-12-10', 'ok' => $without])
            ->assertSessionHasErrors(['notes' => 'Say what is wrong with it.'], errorBag: 'check');
        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => '2026-12-10', 'ok' => $without, 'notes' => 'Red light flashing'])
            ->assertSessionHas('status', 'AED-01 failed its check. Put a sign on it pointing to the nearest working one, and get it fixed today.');
        $this->get(route('defibrillators.show', $defibrillator))->assertSee('This defibrillator may not work.')->assertSee('Red light flashing');

        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => '2026-12-10', 'ok' => $all])
            ->assertSessionHas('status', 'Check recorded. Next check by 17 Dec 2026.');
        $this->assertSame('expiring', $defibrillator->refresh()->status());
        $this->get(route('defibrillators.index'))->assertSee('Pads expire 31 Dec 2026');

        $this->travelTo('2027-01-01 09:00:00');
        $this->assertSame('expired', $defibrillator->refresh()->status());
        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => '2027-01-01', 'ok' => $all])
            ->assertSessionHas('status', 'Check recorded, but the pads have expired. Fit new pads and record their expiry date.');

        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => '2027-01-01', 'ok' => $all, 'pads_expire_on' => '2027-01-01'])
            ->assertSessionHasErrors(['pads_expire_on' => 'New pads should expire in the future.'], errorBag: 'check');
        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => '2027-01-01', 'ok' => $all, 'pads_expire_on' => '2029-01-01'])
            ->assertSessionHas('status', 'Check recorded. Next check by 8 Jan 2027.');
        $this->assertSame('ok', $defibrillator->refresh()->status());
        $this->assertSame('2029-01-01', $defibrillator->pads_expire_on->toDateString());

        $this->travelTo('2027-01-09 09:00:00');
        $this->assertSame('overdue', $defibrillator->refresh()->status());
    }

    public function test_everyone_sees_the_full_list_but_only_editors_check(): void
    {
        $defibrillator = Defibrillator::create(['reference' => 'AED-01', 'location' => 'Reception', 'outside' => true]);
        $defibrillator->checks()->create(['checked_on' => today(), 'passed' => true]);

        $this->actingAs(User::factory()->withPermissions('defibrillators.view')->create());
        $this->get(route('defibrillators.index'))->assertOk()->assertSee('outside, public access')->assertSee('Ready · checked')->assertDontSee('Add a defibrillator');
        $this->get(route('defibrillators.show', $defibrillator))->assertOk()->assertDontSee('Record a check');
        $this->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => today()->toDateString(), 'ok' => array_keys(Defibrillator::CHECKS)])->assertForbidden();
    }

    public function test_a_check_with_nothing_ticked_stays_unticked_after_a_failed_save(): void
    {
        $defibrillator = Defibrillator::create(['reference' => 'AED-01', 'location' => 'Reception']);
        $this->actingAs(User::factory()->withPermissions('defibrillators.view', 'defibrillators.edit')->create());
        $this->get(route('defibrillators.show', $defibrillator))->assertSee('value="ready" checked', false);

        $page = $this->from(route('defibrillators.show', $defibrillator))->followingRedirects()->post(route('defibrillators.checks.store', $defibrillator), ['checked_on' => today()->toDateString()])
            ->assertSee('Say what is wrong with it.');
        foreach (array_keys(Defibrillator::CHECKS) as $check) {
            $page->assertSee('value="'.$check.'"', false)->assertDontSee('value="'.$check.'" checked', false);
        }
    }
}
