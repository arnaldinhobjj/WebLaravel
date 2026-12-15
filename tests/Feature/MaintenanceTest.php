<?php

namespace Tests\Feature;

use App\Models\MaintenanceTask;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private User $planner;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->planner = User::factory()->withPermissions('maintenance.view', 'maintenance.create', 'maintenance.edit', 'maintenance.delete')->create(['name' => 'Alex Morgan']);
        $this->tom = User::factory()->create(['name' => 'Tom Achebe']);
    }

    public function test_a_task_can_be_planned_edited_and_removed(): void
    {
        $this->actingAs($this->planner)->post(route('maintenance.store'), [
            'name' => 'Test the fire alarm', 'asset' => 'Building C', 'every_days' => 7, 'next_due_on' => '2026-12-07', 'assignee_id' => $this->tom->id,
        ])->assertRedirect();

        $task = MaintenanceTask::sole();
        $this->assertSame(['Weekly', $this->tom->id], [$task->intervalLabel(), $task->assignee_id]);

        $this->get(route('maintenance.show', $task))->assertOk()->assertSee('Test the fire alarm')->assertSee('Due 7 Dec 2026');
        $this->put(route('maintenance.update', $task), ['name' => 'Test the fire alarm', 'every_days' => 14, 'next_due_on' => '2026-12-08', 'assignee_id' => ''])->assertRedirect();
        $this->assertSame([14, null], [$task->fresh()->every_days, $task->fresh()->assignee_id]);

        $this->delete(route('maintenance.destroy', $task))->assertRedirect(route('maintenance.index'));
        $this->assertModelMissing($task);
    }

    public function test_the_assignee_can_mark_it_done_and_the_next_due_date_moves_on(): void
    {
        $task = MaintenanceTask::factory()->create(['name' => 'Service generator 2', 'every_days' => 30, 'next_due_on' => '2026-12-01', 'assignee_id' => $this->tom->id]);

        $this->actingAs($this->tom)->post(route('maintenance.done', $task), ['done_on' => '2026-12-03', 'note' => 'Oil changed'])
            ->assertSessionHas('status', 'Logged Service generator 2. Next due 2 Jan 2027.');

        $task->refresh();
        $this->assertSame(['2026-12-03', '2027-01-02'], [$task->last_done_on->toDateString(), $task->next_due_on->toDateString()]);
        $this->get(route('maintenance.show', $task))->assertSee('Oil changed')->assertSee('Tom Achebe');

        // An older completion is logged but doesn't move the schedule back.
        $this->post(route('maintenance.done', $task), ['done_on' => '2026-11-20']);
        $this->assertSame('2027-01-02', $task->fresh()->next_due_on->toDateString());
        $this->assertSame(2, $task->logs()->count());

        $this->post(route('maintenance.done', $task), ['done_on' => '2026-12-05'])->assertSessionHasErrors('done_on');
    }

    public function test_a_double_submit_logs_the_task_once(): void
    {
        $task = MaintenanceTask::factory()->create(['every_days' => 7, 'next_due_on' => '2026-12-04', 'assignee_id' => $this->tom->id]);

        $this->actingAs($this->tom)->post(route('maintenance.done', $task), ['done_on' => '2026-12-04'])->assertSessionHasNoErrors();
        $this->post(route('maintenance.done', $task), ['done_on' => '2026-12-04'])->assertSessionHasNoErrors();
        $this->assertSame(1, $task->logs()->count());

        $this->travel(2)->minutes();
        $this->post(route('maintenance.done', $task), ['done_on' => '2026-12-04']);
        $this->assertSame(2, $task->logs()->count());
    }

    public function test_an_older_completion_does_not_undo_one_logged_meanwhile(): void
    {
        $task = MaintenanceTask::factory()->create(['every_days' => 7, 'next_due_on' => '2026-12-01', 'last_done_on' => '2026-11-24', 'assignee_id' => $this->tom->id]);

        // The planner logs it done today while Tom's form for 2 Dec is on its way.
        $this->meanwhileOnceLoaded(MaintenanceTask::class, fn (MaintenanceTask $loaded) => MaintenanceTask::whereKey($loaded->id)->update(['last_done_on' => '2026-12-04', 'next_due_on' => '2026-12-11']));
        $this->actingAs($this->tom)->post(route('maintenance.done', $task), ['done_on' => '2026-12-02'])->assertSessionHasNoErrors();

        $task->refresh();
        $this->assertSame(['2026-12-04', '2026-12-11'], [$task->last_done_on->toDateString(), $task->next_due_on->toDateString()]);
    }

    public function test_others_can_look_but_not_mark_someone_elses_task_done(): void
    {
        $task = MaintenanceTask::factory()->create(['assignee_id' => $this->planner->id]);

        $this->actingAs($this->tom)->get(route('maintenance.show', $task))->assertOk()->assertDontSee('Mark as done');
        $this->post(route('maintenance.done', $task), ['done_on' => '2026-12-04'])->assertForbidden();
        $this->post(route('maintenance.store'), ['name' => 'X'])->assertForbidden();
        $this->delete(route('maintenance.destroy', $task))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($this->tom->fresh())->get(route('maintenance.index'))->assertForbidden();
    }

    public function test_the_list_shows_what_is_due_soon_and_flags_overdue_tasks(): void
    {
        MaintenanceTask::factory()->create(['name' => 'Late one', 'next_due_on' => '2026-11-30']);
        MaintenanceTask::factory()->create(['name' => 'Today one', 'next_due_on' => '2026-12-04', 'assignee_id' => $this->planner->id]);
        MaintenanceTask::factory()->create(['name' => 'Far one', 'next_due_on' => '2027-02-01']);

        $this->actingAs($this->planner)->get(route('maintenance.index'))
            ->assertSee('1 overdue.')
            ->assertSeeInOrder(['Late one', 'Overdue · 30 Nov', 'Today one', 'Due today'])
            ->assertDontSee('Far one');
        $this->get(route('maintenance.index', ['tab' => 'all']))->assertSee('Far one');
        $this->get(route('maintenance.index', ['mine' => 1]))->assertSee('Today one')->assertDontSee('Late one');
        $this->get(route('calendar.index'))->assertSee('Today one')->assertDontSee('Late one');
    }
}
