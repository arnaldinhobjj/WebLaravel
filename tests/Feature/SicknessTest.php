<?php

namespace Tests\Feature;

use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SicknessTest extends TestCase
{
    use RefreshDatabase;

    public function test_spells_days_and_bradford_score_cover_the_last_52_weeks_of_approved_sick_leave(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $manager = User::factory()->create(['name' => 'Derek Lamar']);
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'manager_id' => $manager->id]);
        $sam = User::factory()->create(['name' => 'Sam Okafor', 'manager_id' => $manager->id]);
        $sick = fn (User $person, string $from, string $to, string $status = 'approved', string $type = 'sick') => LeaveRequest::create([
            'user_id' => $person->id, 'type' => $type, 'starts_on' => $from, 'ends_on' => $to, 'days' => LeaveRequest::workingDays(CarbonImmutable::parse($from), CarbonImmutable::parse($to)), 'status' => $status,
        ]);
        $sick($tom, '2026-11-02', '2026-11-03');
        $sick($tom, '2026-10-02', '2026-10-02');
        $sick($tom, '2026-10-05', '2026-10-05');
        $sick($tom, '2026-09-16', '2026-09-16');
        $sick($tom, '2026-08-10', '2026-08-10');
        $sick($tom, '2025-11-03', '2025-11-04');
        $sick($tom, '2026-12-01', '2026-12-01', 'pending');
        $sick($tom, '2026-07-01', '2026-07-03', 'approved', 'annual');
        $sick($sam, '2026-06-01', '2026-06-12');
        $sick($sam, '2025-12-08', '2025-12-15');

        $this->actingAs($manager)->get(route('sickness.index'))->assertOk()
            ->assertSeeInOrder(['Tom Achebe', '4', '6', '96', 'Informal chat', '3 Nov 2026', 'Sam Okafor', '2', '12', '48', 'No action', '12 Jun 2026']);
        $this->get(route('sickness.show', $tom))->assertOk()
            ->assertSeeInOrder(['4 spells, 6 days', 'Bradford score 96', 'Mon 2 Nov 2026', 'Tue 3 Nov 2026', '2', 'Fri 2 Oct 2026', 'Mon 5 Oct 2026', '2']);

        $sick($tom, '2026-12-07', '2026-12-08');
        $this->get(route('sickness.index'))->assertOk()->assertSeeInOrder(['Tom Achebe', '5', '8', '200', 'First review']);
    }

    public function test_people_see_only_their_own_record_and_their_reports(): void
    {
        // A Thursday, so the sick day three days earlier is a working day.
        $this->travelTo('2026-12-10 09:00:00');
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        LeaveRequest::create(['user_id' => $tom->id, 'type' => 'sick', 'starts_on' => today()->subDays(3), 'ends_on' => today()->subDays(3), 'days' => 1, 'status' => 'approved']);

        $colleague = User::factory()->create();
        $this->actingAs($colleague)->get(route('sickness.index'))->assertOk()->assertDontSee('Tom Achebe');
        $this->get(route('sickness.show', $tom))->assertNotFound();
        $this->actingAs($tom)->get(route('sickness.show', $tom))->assertOk();

        $hr = User::factory()->withPermissions('sickness.view', 'sickness.view_all')->create();
        $this->actingAs($hr)->get(route('sickness.index'))->assertOk()->assertSee('Tom Achebe');
    }
}
