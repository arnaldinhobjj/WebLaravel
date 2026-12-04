<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\MaintenanceTask;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
    }

    public function test_the_feed_merges_recent_events_newest_first(): void
    {
        $me = User::factory()->withPermissions('tickets.view_all', 'tickets.edit', 'incidents.view_all', 'visitors.view')->create(['name' => 'Alex Morgan']);
        $this->actingAs($me);

        $ticket = Ticket::factory()->create(['subject' => 'Printer jam']);
        $this->travelTo('2026-12-04 09:00:00');
        $this->patch(route('tickets.update', $ticket), ['status' => 'in_progress']);

        $this->travelTo('2026-12-04 09:30:00');
        Incident::factory()->create(['title' => 'Spill in bay 2', 'type' => 'environmental', 'severity' => 'high']);
        Visitor::factory()->create(['name' => 'Jo Lindqvist', 'arrived_at' => '2026-12-03 15:00:00']);
        MaintenanceTask::factory()->create()->markDone(today(), $me);
        TrainingRecord::factory()->create(['training_course_id' => TrainingCourse::factory()->create(['name' => 'First aid'])->id]);

        $this->travelTo('2026-12-04 10:00:00');
        $this->get(route('activity.index'))->assertOk()
            ->assertSeeInOrder(['Today', 'Spill in bay 2', 'changed the status from Open to In progress', 'Printer jam', 'Yesterday', 'Jo Lindqvist', 'signed in'])
            ->assertSee('reported high severity environmental')
            ->assertSee('completed First aid'); // training and maintenance are on the Everyone tag

        $this->get(route('activity.index', ['kind' => 'visitors']))->assertSee('Jo Lindqvist')->assertDontSee('Printer jam');
    }

    public function test_it_only_shows_what_you_may_see(): void
    {
        Tag::everyone()->update(['permissions' => ['tickets.view', 'incidents.view']]);
        $person = User::factory()->create();
        Ticket::factory()->create(['subject' => 'My ticket', 'requester_id' => $person->id])->addComment('Any news?', $person);
        Ticket::factory()->create(['subject' => 'Not my ticket'])->addComment('Secret', User::factory()->create());
        Incident::factory()->create(['title' => 'Someone else’s incident']);
        Visitor::factory()->create(['name' => 'Jo Lindqvist', 'arrived_at' => now()]);

        $this->actingAs($person)->get(route('activity.index'))->assertOk()
            ->assertSee('My ticket')->assertSee('replied')
            ->assertDontSee('Not my ticket')->assertDontSee('Someone else’s incident')->assertDontSee('Jo Lindqvist')
            ->assertDontSee('kind=visitors', false);
    }
}
