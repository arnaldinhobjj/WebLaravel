<?php

namespace Tests\Feature;

use App\Models\PulseAnswer;
use App\Models\PulseSubmission;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PulseTest extends TestCase
{
    use RefreshDatabase;

    public function test_answers_are_anonymous_and_once_a_week(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $me = User::factory()->create();

        $this->actingAs($me)->get(route('pulse.index'))->assertOk()->assertSee('How was your week?')->assertDontSee('Results');
        $this->post(route('pulse.store'), ['comment' => 'Hm'])->assertSessionHasErrors(['score' => 'Pick how your week went.']);
        $this->post(route('pulse.store'), ['score' => 6])->assertSessionHasErrors('score');

        $this->post(route('pulse.store'), ['score' => 4, 'comment' => 'Busy but fine'])
            ->assertSessionHas('status', 'Thanks. Your answer is in, with no name on it.');
        $this->post(route('pulse.store'), ['score' => 1])
            ->assertSessionHas('status', 'You’ve already answered this week. Thanks!');

        $this->assertSame(1, PulseAnswer::count());
        $this->assertSame(4, (int) PulseAnswer::sole()->id[14], 'Answer ids are random, not time-ordered.');
        $this->assertSame(['id', 'week_start', 'score', 'comment'], Schema::connection((new PulseAnswer)->getConnectionName())->getColumnListing('pulse_answers'));
        $this->assertSame('2026-12-07', PulseSubmission::sole()->week_start->toDateString());
        $this->get(route('pulse.index'))->assertSee('You’ve answered this week.')->assertSee('Monday 14 Dec')->assertDontSee('How was your week?');

        // A new week opens a new question.
        $this->travelTo('2026-12-14 09:00:00');
        $this->get(route('pulse.index'))->assertSee('How was your week?');
    }

    public function test_results_show_only_finished_weeks_with_enough_answers(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        foreach ([[5, 'Great team'], [3, null], [1, 'Too much overtime']] as [$score, $comment]) {
            PulseAnswer::create(['week_start' => '2026-12-07', 'score' => $score, 'comment' => $comment]);
        }
        foreach ([2, 4] as $score) {
            PulseAnswer::create(['week_start' => '2026-11-30', 'score' => $score, 'comment' => 'Quiet week secret']);
        }

        $hr = User::factory()->withPermissions('pulse.view', 'pulse.results')->create();

        // The current week shows only how many answered, so one new answer can't be picked out.
        $this->actingAs($hr)->get(route('pulse.index'))->assertOk()
            ->assertSeeInOrder(['Results', '7 Dec', '3', 'Shows when the week ends'])
            ->assertDontSee('3.0')->assertDontSee('Great team')->assertDontSee('Comments, week of 7 Dec');
        $this->get(route('pulse.index', ['week' => '2026-12-07']))->assertOk()->assertDontSee('Great team');

        $this->travelTo('2026-12-14 09:00:00');
        $this->get(route('pulse.index'))->assertOk()
            ->assertSeeInOrder(['Results', '7 Dec', '3', '3.0', '30 Nov', '2', 'Too few answers'])
            ->assertSeeInOrder(['Comments, week of 7 Dec', 'Too much overtime', 'Great team'])
            ->assertDontSee('Quiet week secret');

        // Asking for a thin week's comments doesn't reveal them.
        $this->get(route('pulse.index', ['week' => '2026-11-30']))->assertOk()->assertSee('Comments, week of 7 Dec')->assertDontSee('Quiet week secret');
    }

    public function test_answering_needs_the_permission(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs(User::factory()->create())->get(route('pulse.index'))->assertForbidden();
        $this->post(route('pulse.store'), ['score' => 3])->assertForbidden();
    }
}
