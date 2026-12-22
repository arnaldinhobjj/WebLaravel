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

    public function test_editing_a_schedule_keeps_its_rhythm_unless_the_due_date_is_changed(): void
    {
        $other = InspectionTemplate::create(['name' => 'Eyewash station', 'items' => ['Bottles in date']]);
        $schedule = InspectionSchedule::create(['inspection_template_id' => $this->template->id, 'location' => 'Canteen', 'interval' => 1, 'unit' => 'month', 'next_due_on' => '2026-12-14']);
        $fields = ['inspection_template_id' => $other->id, 'location' => 'Yard', 'assignee_id' => $this->inspector->id, 'interval' => 3, 'unit' => 'month'];

        $this->actingAs($this->manager)->get(route('inspections.schedule'))->assertSee(route('inspections.schedule.edit', $schedule));
        $this->get(route('inspections.schedule.edit', $schedule))->assertOk()->assertSee('value="2026-12-14"', false)->assertSee('value="Canteen"', false);

        $this->put(route('inspections.schedule.update', $schedule), $fields + ['next_due_on' => '2026-12-14'])
            ->assertRedirect(route('inspections.schedule'))
            ->assertSessionHas('status', 'Saved Eyewash station: Every 3 months, next due 14 Dec 2026.');
        $schedule->refresh();
        $this->assertSame([$other->id, 'Yard', $this->inspector->id, 3, '2026-12-14'], [
            $schedule->inspection_template_id, $schedule->location, $schedule->assignee_id, $schedule->interval, $schedule->next_due_on->toDateString(),
        ]);
        $this->assertSame(['2027-03-14'], array_map(fn ($date): string => $date->toDateString(), $schedule->dueDatesBetween(today()->addDay(), today()->addMonths(4))));

        $this->put(route('inspections.schedule.update', $schedule), $fields + ['next_due_on' => '2027-01-05'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-05', $schedule->fresh()->next_due_on->toDateString());
    }

    public function test_a_long_overdue_date_can_be_kept_but_not_newly_set(): void
    {
        $schedule = InspectionSchedule::create(['inspection_template_id' => $this->template->id, 'interval' => 1, 'unit' => 'year', 'next_due_on' => '2025-06-01']);
        $fields = ['inspection_template_id' => $this->template->id, 'interval' => 2, 'unit' => 'year'];

        $this->actingAs($this->manager)->put(route('inspections.schedule.update', $schedule), $fields + ['next_due_on' => '2025-05-01'])->assertSessionHasErrors('next_due_on');
        $this->put(route('inspections.schedule.update', $schedule), $fields + ['next_due_on' => '2025-06-01'])->assertSessionHasNoErrors();
        $this->assertSame([2, '2025-06-01'], [$schedule->fresh()->interval, $schedule->fresh()->next_due_on->toDateString()]);
    }

    public function test_a_form_opened_before_an_inspection_was_finished_doesnt_undo_the_next_due_date(): void
    {
        $schedule = InspectionSchedule::create(['inspection_template_id' => $this->template->id, 'location' => 'Canteen', 'interval' => 1, 'unit' => 'month', 'next_due_on' => '2026-12-14']);
        $fields = ['inspection_template_id' => $this->template->id, 'location' => 'Yard', 'unit' => 'month', 'shown_due_on' => '2026-12-14', 'next_due_on' => '2026-12-14'];
        $this->actingAs($this->manager)->get(route('inspections.schedule.edit', $schedule))->assertSee('name="shown_due_on" value="2026-12-14"', false);
        $schedule->update(['next_due_on' => '2027-01-14']);

        // Also after the form came back with an error on another field.
        $this->from(route('inspections.schedule.edit', $schedule))->put(route('inspections.schedule.update', $schedule), $fields + ['interval' => 0])->assertSessionHasErrors('interval');
        $this->get(route('inspections.schedule.edit', $schedule))->assertSee('name="shown_due_on" value="2026-12-14"', false);

        $this->put(route('inspections.schedule.update', $schedule), $fields + ['interval' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Yard', '2027-01-14'], [$schedule->fresh()->location, $schedule->fresh()->next_due_on->toDateString()]);
    }

    public function test_only_people_who_edit_inspections_edit_schedules(): void
    {
        $schedule = InspectionSchedule::create(['inspection_template_id' => $this->template->id, 'interval' => 1, 'unit' => 'month', 'next_due_on' => '2026-12-20']);

        $this->actingAs($this->inspector)->get(route('inspections.schedule'))->assertDontSee(route('inspections.schedule.edit', $schedule));
        $this->get(route('inspections.schedule.edit', $schedule))->assertForbidden();
        $this->put(route('inspections.schedule.update', $schedule), ['inspection_template_id' => $this->template->id, 'interval' => 1, 'unit' => 'day', 'next_due_on' => '2026-12-17'])->assertForbidden();
        $this->assertSame('month', $schedule->fresh()->unit);
    }
}
