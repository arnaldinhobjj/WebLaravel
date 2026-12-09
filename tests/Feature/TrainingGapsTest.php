<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrainingGapsTest extends TestCase
{
    use RefreshDatabase;

    public function test_gaps_list_missing_expired_and_expiring_required_training_once_per_person_and_course(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $viewer = User::factory()->withPermissions('training.view')->create();
        $amy = User::factory()->create(['name' => 'Amy Ross', 'email' => 'amy@example.com']);
        $ben = User::factory()->create(['name' => 'Ben Hale']);
        $cara = User::factory()->create(['name' => 'Cara Lin']);
        $firstAid = TrainingCourse::factory()->create(['name' => 'First aid']);
        $forklift = TrainingCourse::factory()->create(['name' => 'Forklift']);
        TrainingCourse::factory()->create(['name' => 'Not required anywhere']);

        $wardens = Team::factory()->create(['name' => 'Wardens']);
        $wardens->members()->attach([$amy->id, $ben->id, $cara->id]);
        $wardens->requiredCourses()->attach($firstAid);
        $yard = Team::factory()->create(['name' => 'Yard']);
        $yard->members()->attach([$amy->id, $ben->id]);
        $yard->requiredCourses()->attach([$firstAid->id, $forklift->id]);

        TrainingRecord::create(['user_id' => $ben->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2023-11-01', 'expires_on' => '2026-11-01']);
        TrainingRecord::create(['user_id' => $cara->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2023-12-20', 'expires_on' => '2026-12-20']);
        TrainingRecord::create(['user_id' => $ben->id, 'training_course_id' => $forklift->id, 'completed_on' => '2026-06-01', 'expires_on' => '2029-06-01']);

        $this->actingAs($viewer)->get(route('reports.training-gaps'))->assertOk()
            ->assertSeeInOrder(['Amy Ross', 'First aid', 'Never done', 'Wardens, Yard', 'Amy Ross', 'Forklift', 'Ben Hale', 'First aid', 'Expired', 'Cara Lin', 'First aid'])
            ->assertDontSee('Not required anywhere');
        $this->get(route('reports.training-gaps', ['state' => 'expiring']))->assertOk()->assertSee('Cara Lin')->assertDontSee('Amy Ross');
        $this->get(route('reports.training-gaps', ['team' => $yard->id]))->assertOk()->assertSee('Ben Hale')->assertDontSee('Cara Lin');

        $csv = $this->get(route('reports.training-gaps.export', ['team' => $yard->id]))->assertOk()->streamedContent();
        $this->assertSame(4, substr_count($csv, "\n"));
        $this->assertStringContainsString('"Amy Ross",amy@example.com,"Wardens, Yard","First aid","Never done",,', $csv);
    }
}
