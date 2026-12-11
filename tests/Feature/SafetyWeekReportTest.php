<?php

namespace Tests\Feature;

use App\Models\CorrectiveAction;
use App\Models\FireAlarmTest;
use App\Models\FireCallPoint;
use App\Models\FirstAidTreatment;
use App\Models\Incident;
use App\Models\RollCall;
use App\Models\Tag;
use App\Models\ToolboxTalk;
use App\Models\User;
use App\Models\WorkPermit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafetyWeekReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sums_up_a_week_from_the_registers_the_viewer_can_see(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'first_aid.view', 'fire_safety.view', 'roll_call.view', 'toolbox_talks.view')->create();

        $incident = Incident::factory()->create(['title' => 'Slip by the loading bay', 'severity' => 'high', 'occurred_at' => '2026-12-08 14:00']);
        Incident::factory()->create(['title' => 'Last week’s trip', 'severity' => 'low', 'occurred_at' => '2026-12-01 09:00']);
        FirstAidTreatment::create(['occurred_at' => '2026-12-09 11:00', 'patient_name' => 'A visitor', 'location' => 'Canteen', 'injury' => 'Burn to hand', 'treatment' => 'Cooled', 'outcome' => 'hospital']);
        $callPoint = FireCallPoint::create(['code' => 'CP-01', 'location' => 'Reception']);
        FireAlarmTest::create(['fire_call_point_id' => $callPoint->id, 'tested_at' => '2026-12-07 10:00', 'passed' => false, 'note' => 'Sounder quiet']);
        $drill = RollCall::create(['kind' => 'drill', 'started_at' => '2026-12-08 10:00', 'finished_at' => '2026-12-08 10:07']);
        $drill->entries()->createMany([['kind' => 'staff', 'name' => 'Ana', 'status' => 'safe'], ['kind' => 'staff', 'name' => 'Ben']]);
        $talk = ToolboxTalk::create(['topic' => 'Ladder safety', 'given_on' => '2026-12-09']);
        $talk->attendees()->sync([$viewer->id, User::factory()->create()->id]);
        WorkPermit::factory()->create(['title' => 'Hidden hot work', 'status' => 'approved', 'starts_at' => '2026-12-08 08:00', 'ends_at' => '2026-12-08 17:00']);
        CorrectiveAction::create(['incident_id' => $incident->id, 'title' => 'Mark the bay edge', 'due_on' => '2026-12-09']);

        $this->actingAs($viewer)->get(route('reports.safety-week'))->assertOk()
            ->assertSeeInOrder(['Mon 7 Dec to Sun 13 Dec 2026, so far.',
                'Incidents', 'Reported', '1', 'High or critical', '1', 'Slip by the loading bay · High',
                'First aid', 'Treated', '1', 'Went to hospital or needed an ambulance', '1', 'Burn to hand · Canteen · Went to hospital',
                'Fire alarm tests', 'Call points tested', '1', 'Failed', '1', 'Failed: ',
                'Fire roll calls', 'Taken', '1', 'Not accounted for at the end', '1', 'Fire drill, took 7 min, 1 not accounted for',
                'Toolbox talks', 'Given', '1', 'People who attended', '2', 'Ladder safety',
                'Corrective actions', 'Raised', '1', 'Done', '0', 'Overdue now', '1'])
            ->assertDontSee('Last week’s trip')->assertDontSee('Permits to work')->assertDontSee('Hidden hot work')
            ->assertSee(route('reports.safety-week', ['week' => '2026-11-30']))->assertDontSee('Week after');

        $this->get(route('reports.safety-week', ['week' => '2026-12-02']))->assertOk()
            ->assertSee('Mon 30 Nov to Sun 6 Dec 2026.')->assertSee('Last week’s trip')->assertDontSee('Slip by the loading bay')
            ->assertSee(route('reports.safety-week', ['week' => '2026-12-07']));
        $this->get(route('reports.safety-week', ['week' => 'not-a-date']))->assertOk()->assertSee('Mon 7 Dec to Sun 13 Dec 2026');
        $this->get(route('reports.safety-week', ['week' => '2027-06-01']))->assertOk()->assertSee('Mon 7 Dec to Sun 13 Dec 2026');

        $this->actingAs(User::factory()->withPermissions('tickets.view')->create())->get(route('reports.safety-week'))->assertForbidden();
    }

    public function test_compliance_readers_get_last_weeks_summary_in_the_bell_once(): void
    {
        $this->travelTo('2026-12-14 07:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $reader = User::factory()->withPermissions('reports.compliance', 'incidents.view', 'incidents.view_all', 'fire_safety.view')->create();
        $quiet = User::factory()->withPermissions('reports.compliance', 'toolbox_talks.view')->create();
        $other = User::factory()->withPermissions('incidents.view', 'incidents.view_all')->create();
        Incident::factory()->create(['severity' => 'critical', 'occurred_at' => '2026-12-09 10:00']);
        Incident::factory()->create(['severity' => 'low', 'occurred_at' => '2026-12-10 10:00']);

        $this->artisan('reminders:send')->assertSuccessful();
        $this->artisan('reminders:send')->assertSuccessful();

        $bells = fn (User $user): array => $user->fresh()->notifications->filter(fn ($bell): bool => str_starts_with($bell->data['title'], 'Safety week'))
            ->map(fn ($bell): array => [$bell->data['title'], $bell->data['detail'], $bell->data['url']])->values()->all();
        $this->assertSame([['Safety week of 7 Dec', 'Incidents: reported 2, high or critical 1. Fire alarm tests: call points tested 0.', '/reports/safety-week?week=2026-12-07']], $bells($reader));
        $this->assertSame([['Safety week of 7 Dec', 'A quiet week: nothing to report.', '/reports/safety-week?week=2026-12-07']], $bells($quiet));
        $this->assertSame([], $bells($other));
    }

    public function test_a_talk_given_on_the_sunday_counts_towards_its_week(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('toolbox_talks.view')->create();
        ToolboxTalk::create(['topic' => 'Sunday manual handling', 'given_on' => '2026-12-06']);

        $this->actingAs($viewer)->get(route('reports.safety-week', ['week' => '2026-11-30']))->assertOk()->assertSee('Sunday manual handling');
    }
}
