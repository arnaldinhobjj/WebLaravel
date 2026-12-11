<?php

namespace Tests\Feature;

use App\Models\SafetyRole;
use App\Models\Tag;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TrainingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $sam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->manager = User::factory()->withPermissions('training.view', 'training.create', 'training.edit', 'training.delete')->create(['name' => 'Alex Morgan']);
        $this->sam = User::factory()->create(['name' => 'Sam Okafor', 'username' => 'sam.okafor']);
        $this->actingAs($this->manager);
    }

    public function test_courses_can_be_added_renamed_and_deleted(): void
    {
        $this->post(route('training.courses.store'), ['name' => 'First aid', 'valid_for_months' => 36])->assertSessionHas('status', 'Added the course First aid.');
        $this->post(route('training.courses.store'), ['name' => 'First aid'])->assertSessionHasErrors('name');

        $course = TrainingCourse::sole();
        $this->assertSame('Valid 3 years', $course->validityLabel());

        $this->put(route('training.courses.update', $course), ['name' => 'First aid at work', 'valid_for_months' => ''])->assertRedirect();
        $this->assertSame(['First aid at work', null], [$course->fresh()->name, $course->fresh()->valid_for_months]);

        TrainingRecord::factory()->create(['training_course_id' => $course->id]);
        $this->delete(route('training.courses.destroy', $course))->assertRedirect();
        $this->assertSame(0, TrainingRecord::count());
    }

    public function test_a_course_a_safety_role_or_open_request_needs_cannot_be_deleted(): void
    {
        $course = TrainingCourse::factory()->create(['name' => 'First aid at work']);
        $role = SafetyRole::create(['name' => 'First aider', 'training_course_id' => $course->id]);
        $closed = TrainingRequest::create(['user_id' => $this->manager->id, 'training_course_id' => $course->id, 'reason' => 'Cover', 'status' => 'declined']);
        $open = TrainingRequest::create(['user_id' => $this->manager->id, 'training_course_id' => $course->id, 'reason' => 'Cover', 'status' => 'booked']);

        $this->delete(route('training.courses.destroy', $course))
            ->assertSessionHasErrors(['course' => 'First aid at work is the certificate for First aider. Change those safety roles first.']);
        $role->update(['training_course_id' => null]);
        $this->delete(route('training.courses.destroy', $course))
            ->assertSessionHasErrors(['course' => '1 open training request for First aid at work. Decide, book or cancel them first.']);
        $this->assertNotNull($course->fresh());

        $open->update(['status' => 'cancelled']);
        $this->delete(route('training.courses.destroy', $course))->assertSessionHasNoErrors();
        $this->assertNull($course->fresh());
        $this->assertSame(['First aid at work', 'First aid at work'], [$closed->fresh()->name(), $open->fresh()->name()]);
    }

    public function test_a_course_stays_locked_from_the_checks_to_the_delete(): void
    {
        $course = TrainingCourse::factory()->create();
        $connection = DB::connection($course->getConnectionName());
        $outside = $connection->transactionLevel();
        $queries = [];
        $connection->listen(function (QueryExecuted $query) use (&$queries, $connection): void {
            $queries[] = [$connection->transactionLevel(), strtolower($query->sql), $query->bindings];
        });

        $this->delete(route('training.courses.destroy', $course))->assertRedirect(route('training.index'));

        // A safety role or request saved for the course waits for this lock, so it can't slip in after the checks.
        $find = fn (string $pattern): int|false => collect($queries)->search(fn (array $q): bool => $q[0] > $outside && preg_match($pattern, $q[1]) === 1);
        $lock = collect($queries)->search(fn (array $q): bool => $q[0] > $outside && preg_match('/^select\b.*\bfrom\W+training_courses\b/', $q[1]) === 1 && $q[2] === [$course->id]);
        $this->assertIsInt($lock);
        $this->assertLessThan($find('/\bfrom\W+safety_roles\b/'), $lock);
        $this->assertIsInt($find('/^delete\b.*\btraining_courses\b/'));
        $this->assertNull($course->fresh());
    }

    public function test_recording_a_session_for_several_people_sets_their_expiry(): void
    {
        $course = TrainingCourse::factory()->create(['name' => 'Fire warden', 'valid_for_months' => 12]);
        $priya = User::factory()->create(['name' => 'Priya Natarajan']);

        $this->post(route('training.records.store'), ['training_course_id' => $course->id, 'user_ids' => [$this->sam->id, $priya->id], 'completed_on' => '2026-11-30', 'note' => 'Session A'])
            ->assertSessionHas('status', 'Recorded Fire warden for 2 people.');

        $record = TrainingRecord::where('user_id', $this->sam->id)->sole();
        $this->assertSame('2027-11-30', $record->expires_on->toDateString());
        $this->assertSame($this->manager->id, $record->recorded_by_id);

        $this->post(route('training.records.store'), ['training_course_id' => $course->id, 'user_ids' => [$this->sam->id], 'completed_on' => '2026-12-05'])
            ->assertSessionHasErrors('completed_on');
        $this->post(route('training.records.store'), ['training_course_id' => $course->id, 'completed_on' => '2026-12-01'])
            ->assertSessionHasErrors(['user_ids' => 'Tick at least one person.']);
    }

    public function test_the_matrix_shows_the_latest_completion_and_flags_expired_and_expiring_ones(): void
    {
        $firstAid = TrainingCourse::factory()->create(['name' => 'First aid']);
        $forklift = TrainingCourse::factory()->create(['name' => 'Forklift']);
        $induction = TrainingCourse::factory()->create(['name' => 'Site induction', 'valid_for_months' => null]);
        $olga = User::factory()->create(['name' => 'Olga Fine']);

        TrainingRecord::factory()->create(['user_id' => $this->sam->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2024-11-01', 'expires_on' => '2025-11-01']);
        TrainingRecord::factory()->create(['user_id' => $this->sam->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2025-12-20', 'expires_on' => '2026-12-20']);
        TrainingRecord::factory()->create(['user_id' => $this->sam->id, 'training_course_id' => $forklift->id, 'completed_on' => '2025-11-01', 'expires_on' => '2026-11-01']);
        TrainingRecord::factory()->create(['user_id' => $olga->id, 'training_course_id' => $induction->id, 'completed_on' => '2026-03-02', 'expires_on' => null]);

        $this->get(route('training.index'))->assertOk()
            ->assertSee('1 expired')->assertSee('1 running out')
            ->assertSee('Runs out 20 Dec 2026')->assertSee('Expired 1 Nov 2026')->assertSee('Done Mar 2026')
            ->assertDontSee('Expired 1 Nov 2025');

        $this->get(route('training.index', ['problems' => 1]))
            ->assertSee(route('directory.show', $this->sam).'#training', false)
            ->assertDontSee(route('directory.show', $olga).'#training', false);
    }

    public function test_the_directory_profile_and_calendar_show_a_persons_training(): void
    {
        $course = TrainingCourse::factory()->create(['name' => 'First aid']);
        $record = TrainingRecord::factory()->create(['user_id' => $this->manager->id, 'training_course_id' => $course->id, 'completed_on' => '2025-12-20', 'expires_on' => '2026-12-20', 'note' => 'Cert 4471']);

        $this->get(route('directory.show', $this->manager))->assertSee('id="training"', false)->assertSee('Runs out 20 Dec 2026')->assertSee('Cert 4471');
        $this->get(route('calendar.index'))->assertSee('First aid runs out');

        $this->delete(route('training.records.destroy', $record))->assertSessionHas('status', 'Removed the training record.');
        $this->assertModelMissing($record);
    }

    public function test_everyone_may_look_but_only_managers_change_anything(): void
    {
        $course = TrainingCourse::factory()->create();
        $record = TrainingRecord::factory()->create(['training_course_id' => $course->id]);

        $this->actingAs($this->sam)->get(route('training.index'))->assertOk()->assertDontSee('Record training')->assertDontSee('Add course');
        $this->post(route('training.courses.store'), ['name' => 'X'])->assertForbidden();
        $this->post(route('training.records.store'), ['training_course_id' => $course->id, 'user_ids' => [$this->sam->id], 'completed_on' => '2026-12-01'])->assertForbidden();
        $this->delete(route('training.records.destroy', $record))->assertForbidden();
        $this->delete(route('training.courses.destroy', $course))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($this->sam->fresh())->get(route('training.index'))->assertForbidden();
        $this->get(route('directory.show', $this->manager))->assertForbidden();
    }
}
