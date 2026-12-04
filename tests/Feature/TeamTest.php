<?php

namespace Tests\Feature;

use App\Models\Shift;
use App\Models\Tag;
use App\Models\Team;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $helena;

    private User $tom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->manager = User::factory()->withPermissions('teams.view', 'teams.create', 'teams.edit', 'teams.delete')->create(['name' => 'Alex Morgan']);
        $this->helena = User::factory()->create(['name' => 'Helena Brandt']);
        $this->tom = User::factory()->create(['name' => 'Tom Achebe']);
    }

    public function test_a_team_can_be_created_with_members_and_required_training(): void
    {
        $firstAid = TrainingCourse::create(['name' => 'First aid', 'valid_for_months' => 36]);

        $this->actingAs($this->manager)->post(route('teams.store'), [
            'name' => 'First aiders', 'lead_id' => $this->helena->id, 'member_ids' => [$this->tom->id], 'course_ids' => [$firstAid->id],
        ])->assertRedirect();

        $team = Team::sole();
        $this->assertEqualsCanonicalizing([$this->helena->id, $this->tom->id], $team->members->pluck('id')->all());
        $this->assertSame([$firstAid->id], $team->requiredCourses->pluck('id')->all());
        $this->post(route('teams.store'), ['name' => 'First aiders'])->assertSessionHasErrors('name');

        $this->get(route('directory.show', $this->tom))->assertSee('First aiders');
        $this->delete(route('teams.destroy', $team))->assertRedirect(route('teams.index'));
        $this->assertModelMissing($team);
    }

    public function test_the_team_page_shows_who_is_on_shift_and_missing_or_expired_training(): void
    {
        $firstAid = TrainingCourse::create(['name' => 'First aid', 'valid_for_months' => 36]);
        $team = Team::factory()->create(['name' => 'First aiders']);
        $team->members()->attach([$this->helena->id, $this->tom->id]);
        $team->requiredCourses()->attach($firstAid);
        TrainingRecord::create(['user_id' => $this->helena->id, 'training_course_id' => $firstAid->id, 'completed_on' => '2024-01-10', 'expires_on' => '2027-01-10']);
        Shift::create(['user_id' => $this->tom->id, 'starts_at' => '2026-12-04 06:00', 'ends_at' => '2026-12-04 14:00']);

        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get(route('teams.index'))->assertSee('1 training gap')->assertSee('1 on shift now');
        $this->get(route('teams.show', $team))
            ->assertSeeInOrder(['Helena Brandt', 'Until 10 Jan 2027', 'Tom Achebe', 'On shift', 'until 14:00', 'Missing'])
            ->assertDontSee('Change members');
    }

    public function test_the_lead_may_change_members_but_nothing_else(): void
    {
        $team = Team::factory()->create(['name' => 'Night crew', 'lead_id' => $this->helena->id]);
        $team->members()->attach($this->helena);

        $this->actingAs($this->helena)->get(route('teams.edit', $team))->assertOk()->assertSee('Change members')->assertDontSee('name="name"', false);
        $this->put(route('teams.update', $team), ['name' => 'Renamed', 'member_ids' => [$this->tom->id]])->assertRedirect();

        $team->refresh();
        $this->assertSame('Night crew', $team->name);
        $this->assertEqualsCanonicalizing([$this->helena->id, $this->tom->id], $team->members->pluck('id')->all());

        $this->actingAs($this->tom)->put(route('teams.update', $team), ['member_ids' => []])->assertForbidden();
        $this->post(route('teams.store'), ['name' => 'X'])->assertForbidden();
        $this->delete(route('teams.destroy', $team))->assertForbidden();

        Tag::everyone()->update(['permissions' => []]);
        $this->actingAs($this->tom->fresh())->get(route('teams.index'))->assertForbidden();
    }

    public function test_emailing_the_team_ticks_every_member(): void
    {
        $team = Team::factory()->create();
        $team->members()->attach([$this->helena->id, $this->tom->id]);
        $sender = User::factory()->withPermissions('emails.view', 'emails.send')->create();

        $this->actingAs($sender)->get(route('emails.create', ['to' => "{$this->helena->id},{$this->tom->id}"]))
            ->assertSee('value="'.$this->helena->id.'" checked', false)
            ->assertSee('value="'.$this->tom->id.'" checked', false);
    }
}
