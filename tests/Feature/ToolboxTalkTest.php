<?php

namespace Tests\Feature;

use App\Models\ToolboxTalk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToolboxTalkTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisors_record_talks_and_people_see_the_ones_they_heard(): void
    {
        $this->travelTo('2026-12-09 10:00:00');
        $supervisor = User::factory()->withPermissions('toolbox_talks.view', 'toolbox_talks.create')->create(['name' => 'Alex Morgan']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        $this->actingAs($supervisor)->post(route('toolbox-talks.store'), ['topic' => 'Ladders', 'given_on' => '2026-12-09', 'given_by_id' => $supervisor->id])
            ->assertSessionHasErrors(['attendees' => 'Tick who heard the talk.']);
        $this->post(route('toolbox-talks.store'), ['topic' => 'Working at height', 'given_on' => '2026-12-09', 'given_by_id' => $supervisor->id, 'location' => 'Mezzanine', 'attendees' => [$tom->id, $sam->id]])
            ->assertSessionHas('status', 'Talk recorded for 2 people.');
        $this->post(route('toolbox-talks.store'), ['topic' => 'Manual handling', 'given_on' => '2026-12-08', 'given_by_id' => $supervisor->id, 'attendees' => [$sam->id]]);
        $height = ToolboxTalk::where('topic', 'Working at height')->sole();

        $this->actingAs($tom)->get(route('toolbox-talks.index', ['show' => 'mine']))->assertOk()
            ->assertSee('You’ve heard 1 this year')->assertSee('Working at height')->assertDontSee('Manual handling');
        $this->get(route('toolbox-talks.show', $height))->assertOk()->assertSee('Heard by 2')->assertDontSee('Remove this talk');
        $this->get(route('toolbox-talks.create'))->assertForbidden();
        $this->delete(route('toolbox-talks.destroy', $height))->assertForbidden();

        $this->actingAs($supervisor)->delete(route('toolbox-talks.destroy', $height))->assertRedirect(route('toolbox-talks.index'));
        $this->assertSame(['Manual handling'], ToolboxTalk::pluck('topic')->all());
    }
}
