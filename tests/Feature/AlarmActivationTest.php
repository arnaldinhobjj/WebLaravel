<?php

namespace Tests\Feature;

use App\Models\AlarmActivation;
use App\Models\Building;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlarmActivationTest extends TestCase
{
    use RefreshDatabase;

    public function test_activations_are_recorded_and_buildings_with_false_alarms_are_flagged(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $lead = User::factory()->withPermissions('alarms.view', 'alarms.edit')->create(['name' => 'Derek Lamar']);
        $guard = User::factory()->withPermissions('alarms.view', 'alarms.create')->create(['name' => 'Tom Achebe']);
        $warehouse = Building::factory()->create(['name' => 'Warehouse B']);
        $office = Building::factory()->create(['name' => 'Building C']);
        AlarmActivation::create(['building_id' => $warehouse->id, 'activated_at' => '2025-11-01 02:00', 'cause' => 'false_alarm']);
        AlarmActivation::create(['building_id' => $warehouse->id, 'activated_at' => '2026-06-01 02:00', 'cause' => 'fault']);

        $this->actingAs($guard)->post(route('alarms.store'), ['building_id' => $office->id, 'activated_at' => '2026-12-10 03:12', 'cause' => 'staff_error', 'attended_by_id' => $guard->id, 'attended_at' => '2026-12-10 03:00'])
            ->assertSessionHasErrors(['attended_at' => 'Someone can’t have arrived before the alarm went off.']);
        $this->post(route('alarms.store'), ['building_id' => $office->id, 'activated_at' => '2026-12-11 03:12', 'cause' => 'unknown'])->assertSessionHasErrors('activated_at');
        $this->post(route('alarms.store'), [
            'building_id' => $warehouse->id, 'activated_at' => '2026-12-10 03:12', 'zone' => 'Zone 4, goods in', 'cause' => 'intruder',
            'attended_by_id' => $guard->id, 'attended_at' => '2026-12-10 03:31', 'police_called' => 1, 'police_reference' => 'CAD 0412', 'reset_at' => '2026-12-10 04:05',
        ])->assertSessionHas('status', 'Recorded the alarm at Warehouse B.');
        $this->post(route('alarms.store'), ['building_id' => $office->id, 'activated_at' => '2026-12-09 22:40', 'cause' => 'unknown', 'police_reference' => 'ignored'])->assertSessionHas('status');

        $this->assertSame(['Break-in alarm at Warehouse B — Went off Thu 10 Dec, 03:12 in Zone 4, goods in. Recorded by Tom Achebe.'], $lead->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->assertNull(AlarmActivation::where('building_id', $office->id)->first()->police_reference);

        $this->get(route('alarms.index'))->assertOk()
            ->assertSeeInOrder(['Cause not known yet', '1', 'Police response at risk', 'None'])
            ->assertSeeInOrder(['Thu 10 Dec 2026, 03:12', 'Warehouse B', 'Intruder or break-in', 'Tom Achebe', 'after 19 min', 'Called · CAD 0412', '04:05']);
        $this->get(route('alarms.index', ['building' => $office->id]))->assertOk()->assertSee('Not known yet')->assertDontSee('CAD 0412');

        $unknown = AlarmActivation::where('cause', 'unknown')->first();
        $this->put(route('alarms.update', $unknown), ['building_id' => $office->id, 'activated_at' => '2026-12-09 22:40', 'cause' => 'staff_error', 'notes' => 'Cleaner used the wrong code.'])->assertSessionHas('status', 'Saved.');
        $this->get(route('alarms.index'))->assertSee('Cleaner used the wrong code.')->assertSeeInOrder(['Police response at risk', 'None']);

        $this->travelTo('2026-12-20 09:00:00');
        $this->put(route('alarms.update', AlarmActivation::where('cause', 'intruder')->first()), ['building_id' => $warehouse->id, 'activated_at' => '2026-12-10 03:12', 'cause' => 'false_alarm'])->assertSessionHas('status');
        $this->get(route('alarms.index'))->assertSeeInOrder(['Police response at risk', 'Warehouse B (2)']);
    }

    public function test_only_the_recorder_or_an_editor_changes_an_activation(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $building = Building::factory()->create();
        $recorder = User::factory()->withPermissions('alarms.view', 'alarms.create')->create();
        $colleague = User::factory()->withPermissions('alarms.view', 'alarms.create')->create();
        $viewer = User::factory()->withPermissions('alarms.view')->create();
        $activation = AlarmActivation::create(['building_id' => $building->id, 'activated_at' => now()->subHour(), 'cause' => 'unknown', 'recorded_by_id' => $recorder->id]);
        $change = ['building_id' => $building->id, 'activated_at' => now()->subHour()->format('Y-m-d H:i'), 'cause' => 'test'];

        $this->actingAs(User::factory()->create())->get(route('alarms.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('alarms.index'))->assertOk()->assertDontSee(route('alarms.create'));
        $this->post(route('alarms.store'), $change)->assertForbidden();
        $this->actingAs($colleague)->get(route('alarms.edit', $activation))->assertForbidden();
        $this->put(route('alarms.update', $activation), $change)->assertForbidden();
        $this->actingAs($recorder)->put(route('alarms.update', $activation), $change)->assertSessionHas('status', 'Saved.');
        $this->assertSame('test', $activation->fresh()->cause);
    }
}
