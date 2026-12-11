<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Department;
use App\Models\DrivingLicenceCheck;
use App\Models\ForkliftOperator;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\RightToWorkCheck;
use App\Models\SafetyRole;
use App\Models\SafetyRoleHolder;
use App\Models\Tag;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PeopleDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();

        $this->me = User::factory()->withPermissions('directory.view')->create(['name' => 'Alex Morgan']);
        $this->actingAs($this->me);
    }

    public function test_the_directory_finds_people_by_name_job_title_or_department(): void
    {
        $facilities = Department::factory()->create(['name' => 'Facilities']);
        User::factory()->create(['name' => 'Tom Achebe', 'job_title' => 'Security officer', 'department_id' => $facilities->id]);
        User::factory()->create(['name' => 'Sam Okafor', 'job_title' => 'IT support']);

        $this->get(route('directory.index'))->assertOk()->assertSeeInOrder(['Alex Morgan', 'Sam Okafor', 'Tom Achebe']);
        $this->get(route('directory.index', ['q' => 'SECURITY']))->assertSee('Tom Achebe')->assertDontSee('Sam Okafor');
        $this->get(route('directory.index', ['department' => $facilities->id]))->assertSee('Tom Achebe')->assertDontSee('Sam Okafor');
        $this->get(route('directory.index', ['department' => 'none']))->assertSee('Sam Okafor')->assertDontSee('Tom Achebe');
        $this->get(route('directory.index', ['q' => 'nobody-like-this']))->assertSee('Nobody matches.');
    }

    public function test_a_profile_shows_contact_details_and_department_colleagues(): void
    {
        $facilities = Department::factory()->create(['name' => 'Facilities']);
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'username' => 'tom.achebe', 'email' => 'tom@fortvale.test', 'department_id' => $facilities->id]);
        User::factory()->create(['name' => 'Helena Brandt', 'department_id' => $facilities->id]);
        User::factory()->create(['name' => 'Sam Okafor']);

        $this->get('/directory/tom.achebe')->assertOk()
            ->assertSee('tom@fortvale.test')->assertSee('@tom.achebe')
            ->assertSee('Also in Facilities')->assertSee('Helena Brandt')->assertDontSee('Sam Okafor')
            ->assertDontSee('Write an email')->assertDontSee('Their tickets');

        $this->get('/directory/nobody.here')->assertNotFound();
        $this->assertSame(route('directory.show', $tom), url('/directory/tom.achebe'));
    }

    public function test_the_email_link_preselects_the_person(): void
    {
        $sender = User::factory()->withPermissions('directory.view', 'emails.view', 'emails.send')->create();
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        $this->actingAs($sender)->get(route('directory.show', $sam))->assertSee(route('emails.create', ['to' => $sam->id]), false);
        $this->get(route('emails.create', ['to' => $sam->id]))->assertSee('name="people[]" value="'.$sam->id.'" checked', false);
    }

    public function test_everyone_may_open_the_directory_unless_the_everyone_tag_stops_allowing_it(): void
    {
        $person = User::factory()->create();
        $this->actingAs($person)->get(route('directory.index'))->assertOk();

        Tag::everyone()->update(['permissions' => array_values(array_diff(Tag::everyone()->permissions, ['directory.view']))]);

        $this->actingAs($person->fresh())->get(route('directory.index'))->assertForbidden();
        $this->get(route('directory.show', $this->me))->assertForbidden();
    }

    public function test_a_profile_shows_the_checks_the_viewer_may_see(): void
    {
        $this->travelTo('2026-12-04 10:00:00');
        Tag::everyone()->update(['permissions' => ['directory.view']]);
        $hr = User::factory()->withPermissions('right_to_work.view', 'driving_licences.view', 'forklifts.view', 'inductions.view', 'health_surveillance.view', 'safety_roles.view')->create();
        $person = User::factory()->create(['name' => 'Sam Patel']);

        RightToWorkCheck::create(['user_id' => $person->id, 'checked_on' => '2025-01-10', 'method' => 'manual', 'document' => 'evisa', 'expires_on' => '2027-01-20']);
        DrivingLicenceCheck::create(['user_id' => $person->id, 'checked_on' => '2026-10-01', 'valid' => true, 'categories' => 'B', 'points' => 3]);
        ForkliftOperator::create(['user_id' => $person->id, 'kinds' => ['counterbalance'], 'certificate' => 'RTITB-1', 'trained_on' => '2023-11-01', 'expires_on' => '2026-11-01']);
        HealthSurveillanceEnrolment::create(['user_id' => $person->id, 'kind' => 'hearing', 'reason' => 'Noisy area']);
        $course = TrainingCourse::create(['name' => 'First aid at work', 'valid_for_months' => 36]);
        $role = SafetyRole::create(['name' => 'First aider', 'training_course_id' => $course->id]);
        SafetyRoleHolder::create(['safety_role_id' => $role->id, 'user_id' => $person->id, 'building_id' => Building::factory()->create(['name' => 'North Depot'])->id]);
        TrainingRecord::create(['user_id' => $person->id, 'training_course_id' => $course->id, 'completed_on' => '2024-01-10', 'expires_on' => '2027-01-10']);

        $this->actingAs($hr)->get(route('directory.show', $person))->assertOk()
            ->assertSeeInOrder(['Checks', 'Right to work', 'Permission runs out 20 Jan 2027', 'Driver check', '3 points, next check 1 Apr 2027', 'Forklift licence', 'Ran out 1 Nov 2026, must not drive',
                'Site induction', 'Not inducted', 'Health: Hearing (audiometry)', 'Not checked yet', 'First aider (North Depot)', 'Certificate until 10 Jan 2027'])
            ->assertDontSee('DSE assessment');

        $this->actingAs($person)->get(route('directory.show', $person))->assertOk()->assertDontSee('Right to work')->assertDontSee('id="checks"', false);
        $this->actingAs(User::factory()->withPermissions('dse.view')->create())->get(route('directory.show', $person))->assertDontSee('DSE assessment');
        $person->tags()->attach(Tag::factory()->create(['permissions' => ['dse.view']]));
        $this->actingAs($person->fresh())->get(route('directory.show', $person))->assertSee('DSE assessment')->assertSee('Not done yet');
    }
}
