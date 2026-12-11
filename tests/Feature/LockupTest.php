<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\LockupCheck;
use App\Models\LockupPoint;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LockupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_lock_up_records_each_point_and_tells_security_about_problems(): void
    {
        $this->travelTo('2026-12-10 18:30:00');
        $lead = User::factory()->withPermissions('lockups.view', 'lockups.edit')->create(['name' => 'Derek Lamar']);
        $guard = User::factory()->withPermissions('lockups.view', 'lockups.create')->create(['name' => 'Tom Achebe']);
        $office = Building::factory()->create(['name' => 'Main office']);
        $warehouse = Building::factory()->create(['name' => 'Warehouse']);

        $this->actingAs($lead)->put(route('lock-up.checklist.save'), ['points' => ['all' => "Fire exits closed\n\nWindows shut\nFire exits closed", $warehouse->id => 'Roller doors down']])
            ->assertSessionHas('status', 'Saved the lock-up checklist.');
        $this->put(route('lock-up.checklist.save'), ['points' => ['all' => str_repeat('x', 121)]])->assertSessionHasErrors('points.all');
        $this->assertSame(['Fire exits closed', 'Windows shut', 'Roller doors down'], LockupPoint::forBuilding($warehouse)->pluck('name')->all());
        $this->assertSame(['Fire exits closed', 'Windows shut'], LockupPoint::forBuilding($office)->pluck('name')->all());
        [$exits, $windows, $doors] = LockupPoint::forBuilding($warehouse)->all();

        $this->actingAs($guard)->get(route('lock-up.create', $warehouse))->assertOk()->assertSeeInOrder(['Fire exits closed', 'Windows shut', 'Roller doors down', 'Alarm set']);
        $this->post(route('lock-up.store', $office), ['secure' => [$exits->id => 1, $windows->id => 1], 'alarm_set' => 1])
            ->assertRedirect(route('lock-up.index'))->assertSessionHas('status', 'Recorded the lock-up of Main office: all secure.');
        $this->post(route('lock-up.store', $warehouse), ['secure' => [$exits->id => 1, $windows->id => 0, $doors->id => 1], 'note' => [$windows->id => 'Canteen window catch broken'], 'alarm_set' => 0])
            ->assertSessionHas('status', 'Recorded the lock-up with 2 problems. Security has been told.');

        $check = LockupCheck::latest('id')->first();
        $this->assertSame([['Fire exits closed', true], ['Windows shut', false], ['Roller doors down', true]], $check->items->map(fn ($item): array => [$item->point, $item->is_secure])->all());
        $this->assertSame(['Lock-up problem at Warehouse — Windows shut, alarm not set. Checked by Tom Achebe.'], $lead->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $this->assertCount(0, $guard->notifications);

        $this->get(route('lock-up.show', $check))->assertOk()->assertSeeInOrder(['Windows shut', 'Not secure', 'Canteen window catch broken', 'Not set']);
        $this->get(route('lock-up.index'))->assertOk()->assertSeeInOrder(['Main office', 'Today 18:30', 'All secure', 'Warehouse', 'Today 18:30', '2 problems']);

        $this->actingAs($lead)->put(route('lock-up.checklist.save'), ['points' => ['all' => 'Lights off']]);
        $this->get(route('lock-up.show', $check))->assertOk()->assertSee('Windows shut');
    }

    public function test_only_security_records_lock_ups_and_only_editors_change_the_checklist(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $building = Building::factory()->create();
        $viewer = User::factory()->withPermissions('lockups.view')->create();
        $guard = User::factory()->withPermissions('lockups.view', 'lockups.create')->create();

        $this->actingAs(User::factory()->create())->get(route('lock-up.index'))->assertForbidden();
        $this->actingAs($viewer)->get(route('lock-up.index'))->assertOk()->assertDontSee(route('lock-up.create', $building));
        $this->post(route('lock-up.store', $building), ['alarm_set' => 1])->assertForbidden();
        $this->actingAs($guard)->get(route('lock-up.checklist'))->assertForbidden();
        $this->put(route('lock-up.checklist.save'), ['points' => ['all' => 'Lights off']])->assertForbidden();
        $this->post(route('lock-up.store', $building), ['alarm_set' => 1])->assertSessionHas('status');
        $this->assertSame(0, LockupCheck::first()->problems);
    }
}
