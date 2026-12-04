<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Tag;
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
}
