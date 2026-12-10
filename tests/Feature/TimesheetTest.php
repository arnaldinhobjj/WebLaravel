<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\Timesheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TimesheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_someone_fills_in_their_week_and_their_manager_sends_it_back_then_approves_it(): void
    {
        $this->travelTo('2026-12-10 16:00:00');
        $manager = User::factory()->create(['name' => 'Priya Natarajan']);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $manager->id]);
        Shift::create(['user_id' => $sam->id, 'starts_at' => '2026-12-07 08:00', 'ends_at' => '2026-12-07 16:30']);

        $this->actingAs($sam)->get(route('timesheets.index'))->assertOk()->assertSeeInOrder(['Week of 7 Dec 2026', 'Mon 7 Dec', '8.5 h']);
        $this->put(route('timesheets.save', '2026-12-14'), ['action' => 'submit', 'hours' => ['2026-12-14' => 8]])
            ->assertSessionHasErrors(['hours' => 'You can send it once the week has started.'], errorBag: 'timesheet');
        $this->put(route('timesheets.save', '2026-12-07'), ['action' => 'submit', 'hours' => []])
            ->assertSessionHasErrors(['hours' => 'Put down the hours you worked before sending it.'], errorBag: 'timesheet');
        $this->put(route('timesheets.save', '2026-12-07'), ['action' => 'save', 'hours' => ['2026-12-07' => 25]])
            ->assertSessionHasErrors(['hours.2026-12-07' => 'Nobody works more than 24 hours in a day.'], errorBag: 'timesheet');
        $this->put(route('timesheets.save', '2026-12-08'))->assertNotFound();

        $this->put(route('timesheets.save', '2026-12-07'), ['action' => 'save', 'hours' => ['2026-12-07' => '8.5', '2026-12-08' => '7.5', '2026-12-21' => 9]])
            ->assertSessionHas('status', 'Saved. Send it when the week is done.');
        $timesheet = Timesheet::sole();
        $this->assertSame(['draft', 16.0], [$timesheet->status, $timesheet->totalHours()]);
        $this->put(route('timesheets.save', '2026-12-07'), ['action' => 'submit', 'hours' => ['2026-12-07' => '8.5', '2026-12-08' => '9'], 'notes' => ['2026-12-08' => 'Late delivery']])
            ->assertSessionHas('status', 'Sent to Priya Natarajan to approve.');
        $this->assertSame(['submitted', 17.5], [$timesheet->fresh()->status, $timesheet->fresh()->load('entries')->totalHours()]);
        $this->put(route('timesheets.save', '2026-12-07'), ['action' => 'save', 'hours' => ['2026-12-07' => '1']])
            ->assertSessionHasErrors(['hours' => 'This timesheet has been sent and can’t be changed now.'], errorBag: 'timesheet');
        $this->post(route('timesheets.decide', $timesheet), ['decision' => 'approved'])->assertForbidden();
        // What the Decide form sends: when the hours it shows were sent.
        $sent = fn (): array => ['submitted_at' => $timesheet->fresh()->submitted_at->format('Y-m-d H:i:s')];

        $this->actingAs($manager)->get(route('timesheets.show', $timesheet))->assertSee('name="submitted_at" value="2026-12-10 16:00:00"', false);
        $this->get(route('timesheets.index', ['tab' => 'approve']))->assertOk()->assertSeeInOrder(['Sam Okafor', '7 Dec 2026', '17.5']);
        $this->post(route('timesheets.decide', $timesheet), ['decision' => 'rejected', ...$sent()])
            ->assertSessionHasErrors(['decision_note' => 'Say what needs changing.'], errorBag: 'decision');
        $this->post(route('timesheets.decide', $timesheet), ['decision' => 'rejected', 'decision_note' => 'Tuesday was 8.5', ...$sent()])->assertSessionHas('status', 'Sent Sam Okafor’s timesheet back.');

        $this->actingAs($sam)->get(route('timesheets.index'))->assertOk()->assertSee('Sent back by Priya Natarajan: Tuesday was 8.5');
        $this->put(route('timesheets.save', '2026-12-07'), ['action' => 'submit', 'hours' => ['2026-12-07' => '8.5', '2026-12-08' => '8.5']])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('timesheets.decide', $timesheet), ['decision' => 'approved', ...$sent()])->assertSessionHas('status', 'Approved Sam Okafor’s timesheet.');
        $this->assertSame(['approved', null], [$timesheet->fresh()->status, $timesheet->fresh()->decision_note]);
        $this->assertEqualsCanonicalizing(
            ['Timesheet sent back: week of 7 Dec — Tuesday was 8.5', 'Timesheet approved: week of 7 Dec — Approved by Priya Natarajan.'],
            $sam->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all(),
        );
    }

    public function test_only_the_manager_or_an_approver_sees_and_decides_a_timesheet(): void
    {
        $sam = User::factory()->create(['name' => 'Sam Okafor']);
        $timesheet = Timesheet::create(['user_id' => $sam->id, 'week_starts_on' => '2026-11-30', 'status' => 'submitted', 'submitted_at' => now()]);

        $colleague = User::factory()->create();
        $this->actingAs($colleague)->get(route('timesheets.show', $timesheet))->assertNotFound();
        $this->post(route('timesheets.decide', $timesheet), ['decision' => 'approved'])->assertNotFound();
        $this->get(route('timesheets.index', ['tab' => 'approve']))->assertOk()->assertDontSee('Sam Okafor');

        $payroll = User::factory()->withPermissions('timesheets.view', 'timesheets.approve')->create();
        $this->actingAs($payroll)->get(route('timesheets.index', ['tab' => 'approve']))->assertOk()->assertSee('Sam Okafor');
        $this->post(route('timesheets.decide', $timesheet), ['decision' => 'approved', 'submitted_at' => $timesheet->submitted_at->format('Y-m-d H:i:s')])->assertSessionHasNoErrors();
        $this->assertSame('approved', $timesheet->fresh()->status);
    }

    public function test_a_timesheet_that_changes_while_someone_saves_or_decides_it_is_not_overwritten(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $manager = User::factory()->create();
        $sam = User::factory()->create(['manager_id' => $manager->id]);
        $timesheet = Timesheet::create(['user_id' => $sam->id, 'week_starts_on' => '2026-12-07', 'status' => 'draft']);
        $timesheet->entries()->create(['worked_on' => '2026-12-07', 'hours' => 7.5]);
        $changeOnLoad = null;
        Timesheet::retrieved(function (Timesheet $loaded) use (&$changeOnLoad): void {
            if ($changeOnLoad !== null) {
                [$change, $changeOnLoad] = [$changeOnLoad, null];
                Timesheet::whereKey($loaded->id)->update($change);
            }
        });

        // Sent from another tab just after this draft save loads it.
        $changeOnLoad = ['status' => 'submitted', 'submitted_at' => now()];
        $this->actingAs($sam)->put(route('timesheets.save', '2026-12-07'), ['action' => 'save', 'hours' => ['2026-12-07' => 9]])
            ->assertSessionHasErrors(['hours' => 'This timesheet has been sent and can’t be changed now.'], errorBag: 'timesheet');
        $this->assertEquals([7.5], $timesheet->entries()->pluck('hours')->map(fn (mixed $hours): float => (float) $hours)->all());

        // Another approver sends it back just after this one opens it.
        $changeOnLoad = ['status' => 'rejected', 'decision_note' => 'Wrong week'];
        $this->actingAs($manager)->post(route('timesheets.decide', $timesheet), ['decision' => 'approved'])->assertStatus(409);
        $this->assertSame('rejected', $timesheet->refresh()->status);
    }

    public function test_hours_sent_again_after_an_approver_opened_the_timesheet_are_not_approved_unseen(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $manager = User::factory()->create();
        $sam = User::factory()->create(['manager_id' => $manager->id]);
        $payroll = User::factory()->withPermissions('timesheets.view', 'timesheets.approve')->create();
        $this->actingAs($sam)->put(route('timesheets.save', '2026-12-07'), ['action' => 'submit', 'hours' => ['2026-12-07' => '7.5']])->assertSessionHasNoErrors();
        $timesheet = Timesheet::sole();
        $opened = $timesheet->submitted_at->format('Y-m-d H:i:s');

        // Payroll sends it back and Sam sends different hours while the manager still has the first ones open.
        $this->actingAs($payroll)->post(route('timesheets.decide', $timesheet), ['decision' => 'rejected', 'decision_note' => 'Check Monday', 'submitted_at' => $opened])->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $this->actingAs($sam)->put(route('timesheets.save', '2026-12-07'), ['action' => 'submit', 'hours' => ['2026-12-07' => '12']])->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('timesheets.decide', $timesheet), ['decision' => 'approved', 'submitted_at' => $opened])->assertStatus(409);
        $this->assertSame('submitted', $timesheet->refresh()->status);

        $this->post(route('timesheets.decide', $timesheet), ['decision' => 'approved', 'submitted_at' => $timesheet->submitted_at->format('Y-m-d H:i:s')])->assertSessionHas('status');
        $this->assertSame('approved', $timesheet->refresh()->status);
    }
}
