<?php

namespace Tests\Feature;

use App\Models\FireAlarmTest;
use App\Models\FireCallPoint;
use App\Models\FireDrill;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FireSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekly_alarm_tests_rotate_call_points_and_flag_overdue(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $officer = User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create();

        $this->actingAs($officer)->get(route('fire-safety.index'))->assertOk()->assertSee('Never tested');

        $this->post(route('fire-safety.call-points.store'), ['code' => 'cp-01', 'location' => 'Reception'])->assertSessionHas('status', 'Added call point CP-01.');
        $this->post(route('fire-safety.call-points.store'), ['code' => 'CP-02', 'location' => 'Canteen'])->assertSessionHasNoErrors();
        $this->post(route('fire-safety.call-points.store'), ['code' => 'CP-01', 'location' => 'Twin'])
            ->assertSessionHasErrors(['code' => 'There is already a call point with that number.']);
        $first = FireCallPoint::where('code', 'CP-01')->sole();

        $this->post(route('fire-safety.tests.store'), ['fire_call_point_id' => $first->id, 'passed' => '0'])
            ->assertSessionHasErrors(['note' => 'Say what went wrong.']);
        $this->post(route('fire-safety.tests.store'), ['fire_call_point_id' => $first->id, 'passed' => '1'])
            ->assertSessionHas('status', 'Alarm test from CP-01 recorded: passed.');

        $this->get(route('fire-safety.index'))->assertOk()->assertSee('Next due Mon 14 Dec')->assertSee('Use CP-02');

        $this->travelTo('2026-12-16 10:00:00');
        $this->get(route('fire-safety.index'))->assertOk()->assertSee('Overdue since 14 Dec');

        $this->delete(route('fire-safety.call-points.destroy', $first))->assertSessionHas('status', 'Removed call point CP-01 and its tests.');
        $this->assertSame(0, FireAlarmTest::count());
    }

    public function test_drills_record_evacuation_time_and_flag_slow_ones(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $officer = User::factory()->withPermissions('fire_safety.view', 'fire_safety.edit')->create();

        $this->actingAs($officer)->post(route('fire-safety.drills.store'), ['held_on' => '2026-12-07', 'held_at_time' => '11:00', 'minutes' => 2, 'seconds' => 0])
            ->assertSessionHasErrors(['held_at_time' => 'Record a drill once it has happened.']);
        $this->post(route('fire-safety.drills.store'), ['held_on' => '2026-12-07', 'held_at_time' => '09:00', 'minutes' => 0, 'seconds' => 0])
            ->assertSessionHasErrors(['minutes' => 'How long did it take to get everyone out?']);
        $this->post(route('fire-safety.drills.store'), ['held_on' => '2026-12-07', 'held_at_time' => '09:00', 'minutes' => 3, 'seconds' => 5, 'people_count' => 84])
            ->assertSessionHas('status', 'Drill recorded: everyone out in 3 min 05 s. That is over the 3 minute target.');

        $this->assertSame(185, FireDrill::sole()->evacuation_seconds);
        $this->get(route('fire-safety.index'))->assertOk()->assertSee('Next due by 7 Jun 2027');
    }

    public function test_viewers_cannot_record_and_others_cannot_see(): void
    {
        $viewer = User::factory()->withPermissions('fire_safety.view')->create();
        $this->actingAs($viewer)->get(route('fire-safety.index'))->assertOk()->assertDontSee('Record the weekly test');
        $this->post(route('fire-safety.call-points.store'), ['code' => 'CP-09', 'location' => 'Yard'])->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('fire-safety.index'))->assertForbidden();
    }
}
