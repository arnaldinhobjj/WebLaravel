<?php

namespace Tests\Feature;

use App\Models\Inspection;
use App\Models\InspectionSchedule;
use App\Models\InspectionTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InspectionScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $inspector;

    private InspectionTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-16 09:00:00');
        $this->manager = User::factory()->withPermissions('inspections.view', 'inspections.create', 'inspections.edit')->create();
        $this->inspector = User::factory()->withPermissions('inspections.view', 'inspections.create')->create(['name' => 'Priya Natarajan']);
        $this->template = InspectionTemplate::create(['name' => 'First aid kit', 'items' => ['Seal intact']]);
    }

    public function test_a_schedule_shows_on_the_calendar_and_finishing_moves_it_on(): void
    {
        $this->actingAs($this->manager)->post(route('inspections.schedule.store'), [
            'inspection_template_id' => $this->template->id, 'location' => 'Canteen', 'assignee_id' => $this->inspector->id,
            'interval' => 1, 'unit' => 'month', 'next_due_on' => '2026-12-14',
        ])->assertSessionHas('status', 'Scheduled First aid kit: Every month, next due 14 Dec 2026.');
        $schedule = InspectionSchedule::sole();

        $this->get(route('inspections.schedule'))->assertOk()->assertSee('Overdue since 14 Dec 2026')->assertSee('Overdue: First aid kit')->assertSee('Priya Natarajan');
        $this->get(route('inspections.schedule', ['month' => '2027-02']))->assertSee('February 2027')->assertSee('First aid kit');

        $this->actingAs($this->inspector)->post(route('inspections.schedule.start', $schedule))->assertRedirect();
        $inspection = Inspection::sole();
        $this->assertSame([$schedule->id, '2026-12-14', 'Canteen'], [$inspection->inspection_schedule_id, $inspection->due_on->toDateString(), $inspection->location]);
        $this->post(route('inspections.schedule.start', $schedule));
        $this->assertSame(1, Inspection::count());

        $item = $inspection->items()->sole();
        $this->put(route('inspections.update', $inspection), ['finish' => 1, 'items' => [$item->id => ['result' => 'pass']]])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-14', $schedule->fresh()->next_due_on->toDateString());

        $this->actingAs($this->inspector)->post(route('inspections.schedule.store'), [])->assertForbidden();
    }

    public function test_a_long_overdue_schedule_moves_on_past_today(): void
    {
        $schedule = InspectionSchedule::create(['inspection_template_id' => $this->template->id, 'interval' => 1, 'unit' => 'week', 'next_due_on' => '2026-11-25']);

        $schedule->moveOnFrom($schedule->next_due_on);

        $this->assertSame('2026-12-23', $schedule->fresh()->next_due_on->toDateString());
    }

    public function test_the_assignee_is_reminded_on_the_day_and_when_overdue(): void
    {
        InspectionSchedule::create(['inspection_template_id' => $this->template->id, 'assignee_id' => $this->inspector->id, 'interval' => 3, 'unit' => 'month', 'next_due_on' => '2026-12-16']);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame('Inspection due today: First aid kit', $this->inspector->notifications()->sole()->data['title']);

        $this->travelTo('2026-12-17 09:00:00');
        $this->artisan('reminders:send')->assertSuccessful();
        $this->assertSame(2, $this->inspector->notifications()->count());
        $this->assertSame(0, $this->manager->notifications()->count());
    }
}
