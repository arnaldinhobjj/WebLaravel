<?php

namespace Tests\Feature;

use App\Models\Patrol;
use App\Models\PatrolRoute;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatrolTest extends TestCase
{
    use RefreshDatabase;

    private User $planner;

    private User $guard;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 22:00:00');
        $this->planner = User::factory()->withPermissions('patrols.view', 'patrols.create', 'patrols.edit', 'patrols.delete')->create(['name' => 'Alex Morgan']);
        $this->guard = User::factory()->withPermissions('patrols.create', 'incidents.create')->create(['name' => 'Tom Achebe']);
    }

    public function test_a_route_is_planned_and_its_checkpoints_keep_their_history_when_edited(): void
    {
        $this->actingAs($this->planner)->post(route('patrols.routes.store'), [
            'name' => 'Perimeter round', 'every_hours' => 4, 'checkpoints' => "1st floor fire door\n- North gate\n\nnorth gate\nCar park",
        ])->assertRedirect();

        $route = PatrolRoute::sole();
        $this->assertSame(['1st floor fire door', 'North gate', 'Car park'], $route->checkpoints->pluck('name')->all());
        $gate = $route->checkpoints[1];

        $this->put(route('patrols.routes.update', $route), ['name' => 'Perimeter round', 'checkpoints' => "North gate\nLoading bay"])->assertRedirect();
        $route->refresh();
        $this->assertSame(['North gate', 'Loading bay'], $route->checkpoints->pluck('name')->all());
        $this->assertSame($gate->id, $route->checkpoints[0]->id);

        $this->put(route('patrols.routes.update', $route), ['name' => 'Perimeter round', 'checkpoints' => "\n  \n"])->assertSessionHasErrors('checkpoints');
    }

    public function test_a_guard_walks_a_patrol_and_unchecked_checkpoints_count_as_missed(): void
    {
        $route = PatrolRoute::factory()->withCheckpoints('North gate', 'Car park', 'Loading bay')->create(['name' => 'Perimeter round']);
        [$gate, $park] = $route->checkpoints;

        $this->actingAs($this->guard)->post(route('patrols.start', $route))->assertRedirect();
        $patrol = Patrol::sole();
        $this->post(route('patrols.start', $route))->assertRedirect(route('patrols.show', $patrol));
        $this->assertSame(1, Patrol::count());

        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $gate->id])->assertRedirect();
        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $gate->id])->assertSessionHasErrors('checkpoint_id');
        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $park->id, 'problem' => 1])->assertSessionHasErrors('note.'.$park->id);
        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $park->id, 'problem' => 1, 'note' => 'Barrier left open'])->assertRedirect();

        $this->post(route('patrols.finish', $patrol))->assertSessionHas('status', 'Patrol finished. 1 checkpoint missed. 1 problem found.');
        $this->assertSame([1, 1], [$patrol->fresh()->missed_count, $patrol->fresh()->problem_count]);

        $this->get(route('patrols.show', $patrol))->assertSee('Missed')->assertSee('Barrier left open')->assertSee('Report as an incident');
        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $route->checkpoints[2]->id])->assertForbidden();
        $this->get(route('patrols.index'))->assertSee('1 missed');
    }

    public function test_only_the_walker_or_a_planner_may_tick_checkpoints(): void
    {
        $route = PatrolRoute::factory()->withCheckpoints('North gate')->create();
        $patrol = $route->patrols()->create(['user_id' => $this->guard->id, 'started_at' => now()]);
        $other = PatrolRoute::factory()->withCheckpoints('Elsewhere')->create();
        $someone = User::factory()->withPermissions('patrols.create')->create();

        $this->actingAs($someone)->get(route('patrols.show', $patrol))->assertOk()->assertDontSee('Finish patrol');
        $this->post(route('patrols.check', $patrol), ['checkpoint_id' => $route->checkpoints[0]->id])->assertForbidden();
        $this->post(route('patrols.finish', $patrol))->assertForbidden();
        $this->post(route('patrols.routes.store'), ['name' => 'X', 'checkpoints' => 'A'])->assertForbidden();

        $this->actingAs($this->guard)->post(route('patrols.check', $patrol), ['checkpoint_id' => $other->checkpoints[0]->id])->assertNotFound();
        $this->actingAs($this->planner)->post(route('patrols.finish', $patrol))->assertRedirect();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($someone->fresh())->get(route('patrols.index'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('patrols.index'))->assertForbidden();
    }

    public function test_a_route_not_walked_often_enough_is_overdue(): void
    {
        $route = PatrolRoute::factory()->withCheckpoints('North gate')->create(['name' => 'Night round', 'every_hours' => 4]);
        $this->assertTrue($route->isOverdue());

        $route->patrols()->create(['user_id' => $this->guard->id, 'started_at' => now()->subHours(5), 'finished_at' => now()->subHours(5)]);
        $this->assertTrue($route->fresh()->isOverdue());

        $route->patrols()->create(['user_id' => $this->guard->id, 'started_at' => now()->subHour(), 'finished_at' => now()->subHour()]);
        $this->assertFalse($route->fresh()->isOverdue());

        $this->actingAs($this->planner)->get(route('activity.index', ['kind' => 'patrols']))->assertSee('walked the Night round route');
    }
}
