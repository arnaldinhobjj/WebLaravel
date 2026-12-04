<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftRotaTest extends TestCase
{
    use RefreshDatabase;

    private User $planner;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 10:00:00'); // a Wednesday
        $this->planner = User::factory()->withPermissions('shifts.view', 'shifts.create', 'shifts.edit', 'shifts.delete')->create(['name' => 'Alex Morgan']);
        $this->sam = User::factory()->create(['name' => 'Sam Okafor', 'username' => 'sam.okafor']);
        $this->actingAs($this->planner);
    }

    public function test_shifts_are_added_on_each_ticked_day_and_shown_in_the_week(): void
    {
        $this->post(route('shifts.store'), ['user_id' => $this->sam->id, 'dates' => ['2026-12-07', '2026-12-08'], 'start' => '06:00', 'end' => '14:00', 'position' => 'Reception'])
            ->assertRedirect(route('shifts.index', ['week' => '2026-12-07']))
            ->assertSessionHas('status', 'Added 2 shifts for Sam Okafor.');

        $this->assertSame(2, Shift::where('user_id', $this->sam->id)->count());
        $this->get(route('shifts.index'))->assertOk()
            ->assertSee('Week of 7–13 Dec 2026')
            ->assertSeeInOrder(['Sam Okafor', '06:00–14:00', 'Reception', '06:00–14:00', '16']);
    }

    public function test_a_night_shift_ends_the_next_day_and_long_or_overlapping_shifts_are_refused(): void
    {
        $this->post(route('shifts.store'), ['user_id' => $this->sam->id, 'dates' => ['2026-12-10'], 'start' => '22:00', 'end' => '06:00']);
        $night = Shift::sole();
        $this->assertSame('2026-12-11 06:00', $night->ends_at->format('Y-m-d H:i'));
        $this->assertSame('22:00–06:00 (+1)', $night->timeRange());

        $this->post(route('shifts.store'), ['user_id' => $this->sam->id, 'dates' => ['2026-12-11'], 'start' => '05:00', 'end' => '09:00'])
            ->assertSessionHasErrors(['dates' => 'Sam Okafor already has a shift then (Thu 10 Dec, 22:00–06:00 (+1)).']);
        $this->post(route('shifts.store'), ['user_id' => $this->sam->id, 'dates' => ['2026-12-12'], 'start' => '06:00', 'end' => '23:00'])
            ->assertSessionHasErrors(['end' => 'A shift can be at most 16 hours.']);
        $this->post(route('shifts.store'), ['user_id' => $this->sam->id, 'start' => '06:00', 'end' => '14:00'])
            ->assertSessionHasErrors(['dates' => 'Tick at least one day.']);

        $this->assertSame(1, Shift::count());
    }

    public function test_on_shift_now_and_the_directory_profile(): void
    {
        Shift::factory()->create(['user_id' => $this->sam->id, 'starts_at' => '2026-12-09 06:00', 'ends_at' => '2026-12-09 14:00', 'position' => 'Gate']);
        User::factory()->create(['name' => 'Off Duty Olga']);

        $this->get(route('shifts.index'))->assertSeeInOrder(['On shift now', 'Sam Okafor', 'Gate · until 14:00']);
        $this->get(route('directory.show', $this->sam))->assertSee('On shift now')->assertSee('until 14:00');

        $this->travelTo('2026-12-09 15:00:00');
        $this->get(route('shifts.index'))->assertSee('Nobody right now.');
        $this->get(route('directory.show', $this->sam))->assertDontSee('On shift now');
    }

    public function test_last_week_can_be_copied_without_creating_overlaps(): void
    {
        Shift::factory()->create(['user_id' => $this->sam->id, 'starts_at' => '2026-12-01 06:00', 'ends_at' => '2026-12-01 14:00', 'position' => 'Gate']);
        Shift::factory()->create(['user_id' => $this->sam->id, 'starts_at' => '2026-12-02 06:00', 'ends_at' => '2026-12-02 14:00']);
        Shift::factory()->create(['user_id' => $this->sam->id, 'starts_at' => '2026-12-09 10:00', 'ends_at' => '2026-12-09 18:00']);

        $this->get(route('shifts.index'))->assertSee('Copy last week’s 2 shifts into this week');
        $this->post(route('shifts.copy', ['week' => '2026-12-07']))
            ->assertSessionHas('status', 'Copied 1 shift from last week. Skipped 1 that would overlap a shift already planned.');

        $copy = Shift::where('starts_at', '2026-12-08 06:00:00')->sole();
        $this->assertSame('Gate', $copy->position);
    }

    public function test_a_shift_can_be_moved_and_removed(): void
    {
        $shift = Shift::factory()->create(['user_id' => $this->sam->id]);

        $this->put(route('shifts.update', $shift), ['user_id' => $this->planner->id, 'date' => '2026-12-14', 'start' => '14:00', 'end' => '22:00'])
            ->assertRedirect(route('shifts.index', ['week' => '2026-12-14']));
        $this->assertSame([$this->planner->id, '2026-12-14 14:00'], [$shift->fresh()->user_id, $shift->fresh()->starts_at->format('Y-m-d H:i')]);

        $this->delete(route('shifts.destroy', $shift))->assertRedirect(route('shifts.index', ['week' => '2026-12-14']));
        $this->assertModelMissing($shift);
    }

    public function test_everyone_sees_the_rota_but_only_planners_change_it(): void
    {
        $shift = Shift::factory()->create(['user_id' => $this->sam->id, 'starts_at' => '2026-12-10 06:00', 'ends_at' => '2026-12-10 14:00']);

        $this->actingAs($this->sam)->get(route('shifts.index'))->assertOk()->assertSee('06:00–14:00')->assertDontSee('Add shifts')->assertDontSee(route('shifts.edit', $shift));
        $this->get(route('shifts.index', ['mine' => 1]))->assertSee('06:00–14:00');
        $this->actingAs($this->planner)->get(route('shifts.index', ['mine' => 1]))->assertSee('You have no shifts this week.');

        $this->actingAs($this->sam);
        $this->post(route('shifts.store'), ['user_id' => $this->sam->id, 'dates' => ['2026-12-11'], 'start' => '06:00', 'end' => '14:00'])->assertForbidden();
        $this->put(route('shifts.update', $shift), [])->assertForbidden();
        $this->delete(route('shifts.destroy', $shift))->assertForbidden();
        $this->post(route('shifts.copy'))->assertForbidden();
    }
}
