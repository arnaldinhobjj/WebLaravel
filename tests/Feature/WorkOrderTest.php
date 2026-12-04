<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Incident;
use App\Models\MaintenanceTask;
use App\Models\Tag;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $planner;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->planner = User::factory()->withPermissions('work_orders.view', 'work_orders.create', 'work_orders.edit', 'work_orders.delete')->create(['name' => 'Alex Morgan']);
        $this->tom = User::factory()->create(['name' => 'Tom Achebe']);
    }

    public function test_anyone_can_raise_one_with_a_checklist_but_only_planners_assign_it(): void
    {
        $building = Building::factory()->create(['name' => 'Workshop']);

        $this->actingAs($this->tom)->post(route('work-orders.store'), [
            'title' => 'Fix the roller door', 'priority' => 'high', 'building_id' => $building->id, 'assignee_id' => $this->tom->id,
            'checklist' => "- Isolate the motor\n\n* Replace the spring\nTest it", 'due_on' => '2026-12-06',
        ])->assertRedirect();

        $order = WorkOrder::sole();
        $this->assertSame(['open', 'high', $this->tom->id, null], [$order->status, $order->priority, $order->requested_by_id, $order->assignee_id]);
        $this->assertSame(['Isolate the motor', 'Replace the spring', 'Test it'], $order->items->pluck('label')->all());

        $this->post(route('work-orders.store'), ['title' => 'Back in time', 'priority' => 'low', 'due_on' => '2026-12-01'])->assertSessionHasErrors('due_on');

        $this->actingAs($this->planner)->put(route('work-orders.update', $order), [
            'title' => 'Fix the roller door', 'priority' => 'urgent', 'building_id' => $building->id, 'assignee_id' => $this->tom->id, 'due_on' => '2026-12-05',
        ])->assertRedirect();
        $this->get(route('work-orders.show', $order))
            ->assertSee('changed the priority from High to Urgent')
            ->assertSee('assigned it to Tom Achebe')
            ->assertSee('set the due date to 5 Dec 2026');
    }

    public function test_the_assignee_works_through_the_checklist_and_finishes_it(): void
    {
        $order = WorkOrder::factory()->create(['assignee_id' => $this->tom->id, 'requested_by_id' => $this->planner->id]);
        $item = $order->items()->create(['label' => 'Replace the spring']);

        $this->actingAs($this->tom)->patch(route('work-orders.items.toggle', [$order, $item]))->assertRedirect();
        $this->assertSame($this->tom->id, $item->fresh()->done_by_id);
        $this->post(route('work-orders.items.store', $order), ['label' => 'Oil the rails'])->assertRedirect();
        $this->post(route('work-orders.notes.store', $order), ['body' => 'Spring ordered.'])->assertRedirect();

        $this->patch(route('work-orders.status', $order), ['status' => 'done'])->assertSessionHas('status', 'Status changed to Done.');
        $this->assertNotNull($order->fresh()->completed_at);
        $this->get(route('work-orders.show', $order))->assertSee('Oil the rails')->assertSee('Spring ordered.')->assertSee('changed the status from Open to Done');

        $this->get(route('work-orders.index'))->assertDontSee($order->title);
        $this->get(route('work-orders.index', ['tab' => 'done']))->assertSee($order->title);
    }

    public function test_others_can_follow_it_but_not_work_on_it(): void
    {
        $order = WorkOrder::factory()->create(['assignee_id' => $this->planner->id]);
        $item = $order->items()->create(['label' => 'Step']);
        $other = WorkOrder::factory()->create(['assignee_id' => $this->tom->id]);

        $this->actingAs($this->tom)->get(route('work-orders.show', $order))->assertOk()->assertDontSee('Change status')->assertDontSee('Add a note');
        $this->patch(route('work-orders.status', $order), ['status' => 'done'])->assertForbidden();
        $this->patch(route('work-orders.items.toggle', [$order, $item]))->assertForbidden();
        $this->patch(route('work-orders.items.toggle', [$other, $item]))->assertNotFound();
        $this->post(route('work-orders.notes.store', $order), ['body' => 'Hi'])->assertForbidden();
        $this->put(route('work-orders.update', $order), ['title' => 'X', 'priority' => 'low'])->assertForbidden();
        $this->delete(route('work-orders.destroy', $order))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($this->tom->fresh())->get(route('work-orders.index'))->assertForbidden();
    }

    public function test_finishing_one_raised_from_a_maintenance_task_logs_the_task(): void
    {
        $task = MaintenanceTask::factory()->create(['name' => 'Service generator 2', 'every_days' => 30, 'next_due_on' => '2026-12-01']);

        $this->actingAs($this->planner)->get(route('work-orders.create', ['maintenance_task' => $task->id]))->assertSee('Service generator 2');
        $this->post(route('work-orders.store'), ['title' => 'Service generator 2', 'priority' => 'normal', 'maintenance_task_id' => $task->id])->assertRedirect();

        $order = WorkOrder::sole();
        $this->patch(route('work-orders.status', $order), ['status' => 'done'])->assertSessionHas('status', 'Status changed to Done. Service generator 2 is logged as done.');
        $this->assertSame(['2026-12-04', '2027-01-03'], [$task->fresh()->last_done_on->toDateString(), $task->fresh()->next_due_on->toDateString()]);
    }

    public function test_an_incident_can_only_be_linked_by_someone_who_sees_it(): void
    {
        $incident = Incident::factory()->create(['title' => 'Door closer broken', 'reported_by_id' => $this->planner->id]);

        $this->actingAs($this->tom)->get(route('work-orders.create', ['incident' => $incident->id]))->assertDontSee('Door closer broken');
        $this->post(route('work-orders.store'), ['title' => 'Something', 'priority' => 'low', 'incident_id' => $incident->id]);
        $this->assertNull(WorkOrder::sole()->incident_id);
    }

    public function test_late_and_assigned_work_shows_on_the_list_and_calendar(): void
    {
        WorkOrder::factory()->create(['title' => 'Late job', 'due_on' => '2026-12-02', 'assignee_id' => $this->planner->id]);
        WorkOrder::factory()->create(['title' => 'Someone elses job', 'due_on' => '2026-12-08', 'assignee_id' => $this->tom->id]);

        $this->actingAs($this->planner)->get(route('work-orders.index'))->assertSee('1 late.')->assertSeeInOrder(['Late job', 'Someone elses job']);
        $this->get(route('work-orders.index', ['tab' => 'mine']))->assertSee('Late job')->assertDontSee('Someone elses job');
        $this->get(route('calendar.index'))->assertSee('Late job')->assertDontSee('Someone elses job');
        $this->get(route('activity.index', ['kind' => 'work_orders']))->assertSee('raised a work order');
    }
}
