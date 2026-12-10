<?php

namespace Tests\Feature;

use App\Models\FgasUnit;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FgasTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_refrigerant_held_sets_how_often_a_unit_is_leak_checked(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $keeper = User::factory()->withPermissions('fgas.view', 'fgas.edit')->create();

        $this->actingAs($keeper)->post(route('fgas.store'), ['reference' => 'AC 9', 'name' => 'Lab chiller', 'refrigerant' => 'R999', 'charge_kg' => 3])
            ->assertSessionHasErrors(['gwp' => 'Give its GWP (global warming potential); it’s on the label or the refrigerant’s data sheet.'], errorBag: 'unit');
        $this->post(route('fgas.store'), ['reference' => 'ac 1', 'name' => 'Server room air conditioning', 'refrigerant' => 'r410a', 'charge_kg' => 4.2])
            ->assertSessionHas('status', 'Added AC 1: 8.77 tonnes CO2e. Record its last leak check.');
        $this->post(route('fgas.store'), ['reference' => 'HP 1', 'name' => 'Canteen heat pump', 'refrigerant' => 'R32', 'charge_kg' => 2.5])
            ->assertSessionHas('status', 'Added HP 1: 1.69 tonnes CO2e. Under 5 tonnes, so it doesn’t need regular leak checks.');
        $this->post(route('fgas.store'), ['reference' => 'CH 1', 'name' => 'Cold store chiller', 'refrigerant' => 'R404A', 'charge_kg' => 130]);
        $this->post(route('fgas.store'), ['reference' => 'VRF 1', 'name' => 'Office VRF', 'refrigerant' => 'R410A', 'charge_kg' => 28, 'has_leak_detection' => '1']);

        $units = FgasUnit::orderBy('reference')->get()->keyBy('reference');
        $this->assertSame(['R410A', 2088, 12], [$units['AC 1']->refrigerant, $units['AC 1']->gwp, $units['AC 1']->checkEveryMonths()]);
        $this->assertSame(['exempt', null], [$units['HP 1']->status(), $units['HP 1']->checkEveryMonths()]);
        $this->assertSame([509.86, 3, true, true], [$units['CH 1']->tonnesCo2e(), $units['CH 1']->checkEveryMonths(), $units['CH 1']->needsLeakDetection(), $units['CH 1']->isTopUpBanned()]);
        $this->assertSame([58.46, 12, false], [$units['VRF 1']->tonnesCo2e(), $units['VRF 1']->checkEveryMonths(), $units['VRF 1']->needsLeakDetection()]);

        $this->get(route('fgas.index'))->assertSeeInOrder(['Leaking', '0', 'Overdue or never checked', '3', 'Held, tonnes CO2e', '578.8', 'AC 1', 'Not checked yet', 'CH 1', 'Not checked yet', 'Needs leak detection', 'VRF 1'])
            ->assertDontSee('HP 1');

        $ac = $units['AC 1'];
        $this->post(route('fgas.checks.store', $ac), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'leak', 'refilled_kg' => 5])
            ->assertSessionHasErrors(['notes' => 'Say where it leaked and what was done.', 'refilled_kg' => 'That is more than it holds (4.20 kg).'], errorBag: 'check');
        $this->post(route('fgas.checks.store', $ac), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'none', 'repaired' => '1'])
            ->assertSessionHasErrors(['repaired' => 'Only a leak can be repaired.'], errorBag: 'check');
        $this->post(route('fgas.checks.store', $ac), ['checked_on' => '2026-12-01', 'engineer' => 'CoolAir', 'result' => 'leak', 'repaired' => '1', 'refilled_kg' => 1.5, 'notes' => 'Flare joint remade.'])
            ->assertSessionHas('status', 'Leak recorded on AC 1 and repaired. Check it again by 1 Jan 2027 to show the repair worked.');
        $this->get(route('fgas.show', $ac))->assertSeeInOrder(['Leak · re-check by 1 Jan 2027', 'Leak found on 1 Dec 2026: Flare joint remade.', 'Repaired; a follow-up check is needed by 1 Jan 2027', 'Leak checks', 'Every 12 months', '1 Dec 2026', 'Leak, repaired', '1.50 kg', 'CoolAir', 'Flare joint remade.']);
        $this->post(route('fgas.checks.store', $ac), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'none'])
            ->assertSessionHas('status', 'Check saved. Next one due by 10 Dec 2027.');

        $this->post(route('fgas.checks.store', $units['CH 1']), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'none', 'refilled_kg' => 2])
            ->assertSessionHas('status', 'Check saved. Next one due by 10 Mar 2027. Only recycled or reclaimed refrigerant can be used to top it up.');
        $this->post(route('fgas.checks.store', $units['HP 1']), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'none'])
            ->assertSessionHas('status', 'Check saved. It doesn’t need regular leak checks.');
        // An older check typed in late doesn't set what happens next; the later one does.
        $this->post(route('fgas.checks.store', $units['HP 1']), ['checked_on' => '2026-11-20', 'engineer' => 'CoolAir', 'result' => 'leak', 'notes' => 'Valve cap missing.'])
            ->assertSessionHas('status', 'Leak recorded on HP 1. The one on 10 Dec 2026 is later, so it still sets HP 1’s status.');
        $this->post(route('fgas.checks.store', $units['CH 1']), ['checked_on' => '2026-12-05', 'engineer' => 'CoolAir', 'result' => 'leak', 'notes' => 'Weeping flange.'])
            ->assertSessionHas('status', 'Leak recorded on CH 1. The one on 10 Dec 2026 is later, so it still sets CH 1’s status.');
        $this->assertSame(['exempt', 'ok'], [$units['HP 1']->fresh()->status(), $units['CH 1']->fresh()->status()]);

        // 1.5 kg of R410A and 2 kg of R404A: 3.13 + 7.84 tonnes.
        $this->get(route('fgas.index', ['tab' => 'all']))->assertSeeInOrder(['Leaking', '0', 'Overdue or never checked', '1', 'Topped up, last 12 months', '3.50 kg', '10.98 t CO2e']);

        $this->post(route('fgas.retire', $ac))->assertSessionHas('status', 'AC 1 retired. Keep its records for 5 years, and have the gas recovered by a certified engineer.');
        $this->post(route('fgas.checks.store', $ac), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'none'])->assertStatus(422);
    }

    public function test_the_f_gas_register_needs_its_permissions(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $unit = FgasUnit::create(['reference' => 'AC 1', 'name' => 'Server room', 'refrigerant' => 'R410A', 'gwp' => 2088, 'charge_kg' => 4.2]);

        $this->actingAs(User::factory()->withPermissions('fgas.view')->create());
        $this->get(route('fgas.show', $unit))->assertOk()->assertDontSee('Record a leak check');
        $this->post(route('fgas.checks.store', $unit), ['checked_on' => '2026-12-10', 'engineer' => 'CoolAir', 'result' => 'none'])->assertForbidden();
        $this->post(route('fgas.store'), ['reference' => 'AC 2', 'name' => 'x', 'refrigerant' => 'R32', 'charge_kg' => 1])->assertForbidden();

        $this->actingAs(User::factory()->create())->get(route('fgas.index'))->assertForbidden();
    }
}
