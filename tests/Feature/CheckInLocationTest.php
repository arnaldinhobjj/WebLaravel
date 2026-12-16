<?php

namespace Tests\Feature;

use App\Models\LoneWorkSession;
use App\Models\Patrol;
use App\Models\PatrolCheck;
use App\Models\PatrolRoute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInLocationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 18:00:00');
    }

    public function test_lone_working_check_ins_keep_where_the_phone_was(): void
    {
        $sam = User::factory()->withPermissions('lone_working.view', 'lone_working.create')->create(['name' => 'Sam Okafor']);
        $monitor = User::factory()->withPermissions('lone_working.view', 'lone_working.monitor')->create();

        $this->actingAs($sam)->get(route('lone-working.index'))->assertSee('data-geo-form', false);
        $this->post(route('lone-working.start'), ['location' => 'Yard', 'finish_at' => '20:00', 'check_every_minutes' => 60, 'latitude' => '53.4808', 'longitude' => '-2.2426', 'accuracy' => '8'])
            ->assertSessionHasNoErrors();
        $session = LoneWorkSession::sole();
        $this->assertSame([53.4808, -2.2426, 8], [$session->check_in_latitude, $session->check_in_longitude, $session->check_in_accuracy_metres]);

        $this->actingAs($monitor)->get(route('lone-working.index'))->assertSee('openstreetmap.org/?mlat=53.4808&amp;mlon=-2.2426', false);

        // A check-in without a position doesn't keep the old one.
        $this->travelTo('2026-12-09 18:30:00');
        $this->actingAs($sam)->post(route('lone-working.check-in', $session))->assertSessionHasNoErrors();
        $this->assertNull($session->fresh()->check_in_latitude);

        $this->post(route('lone-working.check-in', $session), ['latitude' => '123', 'longitude' => '0'])->assertSessionHasErrors('latitude');
        $this->post(route('lone-working.check-in', $session), ['latitude' => '53.48'])->assertSessionHasErrors('longitude');
    }

    public function test_patrol_checkpoints_keep_where_the_phone_was(): void
    {
        $guard = User::factory()->withPermissions('patrols.view', 'patrols.create')->create();
        $route = PatrolRoute::factory()->withCheckpoints('North gate', 'Car park')->create(['name' => 'Perimeter round']);
        $this->actingAs($guard)->post(route('patrols.start', $route));
        $patrol = Patrol::sole();
        $gate = $route->checkpoints()->where('name', 'North gate')->sole();
        $park = $route->checkpoints()->where('name', 'Car park')->sole();

        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $gate->id, 'latitude' => '51.5', 'longitude' => '-0.12', 'accuracy' => '20'])->assertRedirect();
        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $park->id])->assertRedirect();

        $gateCheck = PatrolCheck::where('checkpoint_name', 'North gate')->sole();
        $this->assertSame([51.5, -0.12, 20], [$gateCheck->latitude, $gateCheck->longitude, $gateCheck->accuracy_metres]);
        $this->assertNull(PatrolCheck::where('checkpoint_name', 'Car park')->sole()->latitude);
        $this->get(route('patrols.show', $patrol))->assertSee('openstreetmap.org/?mlat=51.5&amp;mlon=-0.12', false);
    }
}
