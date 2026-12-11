<?php

namespace Tests\Feature;

use App\Models\Forklift;
use App\Models\ForkliftCheck;
use App\Models\ForkliftOperator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForkliftTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_pre_use_check_takes_the_truck_off_until_one_passes(): void
    {
        $this->travelTo('2026-12-10 07:30:00');
        $keeper = User::factory()->withPermissions('forklifts.view', 'forklifts.check', 'forklifts.edit')->create();
        $this->actingAs($keeper);
        $this->post(route('forklifts.store'), ['reference' => 'flt 2', 'kind' => 'counterbalance', 'make_model' => 'Toyota 8FBE18'])
            ->assertSessionHas('status', 'Added FLT 2.');
        $truck = Forklift::sole();
        $this->assertSame('unchecked', $truck->status());

        $driver = User::factory()->withPermissions('forklifts.view', 'forklifts.check')->create(['name' => 'Tom Achebe']);
        $this->post(route('forklifts.operators.store'), ['user_id' => $driver->id, 'kinds' => ['counterbalance'], 'trained_on' => '2026-01-15'])
            ->assertSessionHas('status', 'Licence recorded for Tom Achebe.');
        $this->assertSame('2029-01-15', ForkliftOperator::sole()->expires_on->toDateString(), 'Three years by default.');

        $this->actingAs($driver);
        $everyCheck = array_keys(Forklift::CHECKS);
        $this->post(route('forklifts.checks.store', $truck), ['ok' => $everyCheck, 'hours' => 9870])
            ->assertSessionHas('status', 'FLT 2 passed its check. Safe to use today.');
        $this->assertSame('ok', $truck->refresh()->status());

        // A fault needs a note and fails the check; the hour meter can't go backwards.
        $withoutWarnings = array_values(array_diff($everyCheck, ['warnings']));
        $this->post(route('forklifts.checks.store', $truck), ['ok' => $withoutWarnings, 'hours' => 9874])
            ->assertSessionHasErrors(['notes' => 'Say what is wrong with anything not ticked.'], errorBag: 'check');
        $this->post(route('forklifts.checks.store', $truck), ['ok' => $withoutWarnings, 'hours' => 9000, 'notes' => 'Reversing alarm silent'])
            ->assertSessionHasErrors(['hours' => 'The hour meter read 9870 last time, so it can’t be lower now.'], errorBag: 'check');
        $this->post(route('forklifts.checks.store', $truck), ['ok' => $withoutWarnings, 'hours' => 9874, 'notes' => 'Reversing alarm silent'])
            ->assertSessionHas('status', 'FLT 2 failed its check. Don’t use it: take the key out, tag it off, and tell whoever looks after the trucks.');
        $this->assertSame(['warnings'], ForkliftCheck::latest('id')->first()->faults);

        // Still off road the next day, until a check passes.
        $this->travelTo('2026-12-11 07:30:00');
        $this->assertSame('failed', $truck->refresh()->status());
        $this->get(route('forklifts.show', $truck))->assertOk()
            ->assertSee('Do not use. Its last check found: Horn, lights, beacon and reversing alarm work.', false);
        $this->get(route('forklifts.index'))->assertOk()->assertSee('Off road · failed its check');

        // The form re-ticks what was ticked when the check fails validation.
        $this->followingRedirects()->from(route('forklifts.show', $truck))
            ->post(route('forklifts.checks.store', $truck), ['ok' => ['forks']])
            ->assertSee('value="forks" checked', false)
            ->assertDontSee('value="mast" checked', false);

        $this->post(route('forklifts.checks.store', $truck), ['ok' => $everyCheck]);
        $this->assertSame('ok', $truck->refresh()->status());
    }

    public function test_only_an_in_date_licence_for_that_kind_of_truck_lets_someone_check_it_out(): void
    {
        $this->travelTo('2026-12-10 07:30:00');
        $reach = Forklift::create(['reference' => 'RT 1', 'kind' => 'reach']);
        $counterbalance = Forklift::create(['reference' => 'FLT 1', 'kind' => 'counterbalance']);
        $everyCheck = array_keys(Forklift::CHECKS);

        $unlicensed = User::factory()->withPermissions('forklifts.view', 'forklifts.check')->create();
        $this->actingAs($unlicensed)->post(route('forklifts.checks.store', $counterbalance), ['ok' => $everyCheck])
            ->assertSessionHasErrors(['operator' => 'You don’t hold a licence to drive forklifts here, so you can’t check one out for use.'], errorBag: 'check');

        $driver = User::factory()->withPermissions('forklifts.view', 'forklifts.check')->create();
        $licence = ForkliftOperator::create(['user_id' => $driver->id, 'kinds' => ['counterbalance'], 'trained_on' => '2023-11-01', 'expires_on' => '2026-11-30']);
        $this->actingAs($driver)->post(route('forklifts.checks.store', $counterbalance), ['ok' => $everyCheck])
            ->assertSessionHasErrors(['operator' => 'Your licence ran out on 30 Nov 2026. Book a refresher before you drive.'], errorBag: 'check');
        $this->get(route('forklifts.show', $counterbalance))->assertOk()
            ->assertSee('You need an in-date licence for this kind of truck to check it out.')
            ->assertDontSee('Save check');

        $licence->update(['expires_on' => '2027-01-20']);
        $this->post(route('forklifts.checks.store', $reach), ['ok' => $everyCheck])
            ->assertSessionHasErrors(['operator' => 'Your licence doesn’t cover a reach truck.'], errorBag: 'check');
        $this->post(route('forklifts.checks.store', $counterbalance), ['ok' => $everyCheck])->assertSessionHasNoErrors();
        $this->assertSame(1, ForkliftCheck::count());

        // Shown as due on the operators tab; only editors can record training.
        $this->get(route('forklifts.index', ['tab' => 'operators']))->assertOk()->assertSee('Refresher by 20 Jan 2027');
        $this->post(route('forklifts.operators.store'), ['user_id' => $driver->id, 'kinds' => ['reach'], 'trained_on' => '2026-12-10'])->assertForbidden();

        $keeper = User::factory()->withPermissions('forklifts.view', 'forklifts.edit')->create();
        $this->actingAs($keeper)->post(route('forklifts.operators.store'), ['user_id' => $driver->id, 'kinds' => ['counterbalance', 'reach'], 'trained_on' => '2026-12-10'])
            ->assertSessionHas('status', "Licence renewed for {$driver->name}.");
        $this->assertSame(['counterbalance', 'reach'], ForkliftOperator::sole()->kinds);
        $this->assertSame('2029-12-10', ForkliftOperator::sole()->expires_on->toDateString());
    }
}
