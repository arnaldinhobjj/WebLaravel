<?php

namespace Tests\Feature;

use App\Models\Incident;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncidentTest extends TestCase
{
    use RefreshDatabase;

    private User $investigator;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-04 10:00:00');
        $this->investigator = User::factory()->withPermissions('incidents.view', 'incidents.view_all', 'incidents.create', 'incidents.edit')->create(['name' => 'Derek Lamar']);
        $this->reporter = User::factory()->create(['name' => 'Tom Achebe']);
    }

    public function test_anyone_can_report_an_incident_and_follow_it(): void
    {
        $this->actingAs($this->reporter)->get(route('incidents.create'))->assertOk();
        $this->post(route('incidents.store'), [
            'title' => 'Pallet fell in aisle 4', 'type' => 'near_miss', 'severity' => 'medium',
            'location' => 'Warehouse B', 'occurred_at' => '2026-12-04T08:30', 'description' => 'Nobody hurt.',
        ])->assertRedirect();

        $incident = Incident::sole();
        $this->assertSame([$this->reporter->id, 'open'], [$incident->reported_by_id, $incident->status]);

        $this->get(route('incidents.show', $incident))->assertOk()->assertSee('Pallet fell in aisle 4')->assertSee('Warehouse B')->assertDontSee('Nobody yet');
        $this->post(route('incidents.notes.store', $incident), ['body' => 'Photo is with security.'])->assertRedirect();
        $this->get(route('incidents.show', $incident))->assertSee('Photo is with security.');

        $this->post(route('incidents.store'), ['title' => 'Later', 'type' => 'fire', 'severity' => 'low', 'occurred_at' => '2026-12-05T08:00', 'description' => 'x'])
            ->assertSessionHasErrors('occurred_at');
    }

    public function test_reporters_only_see_their_own_incidents(): void
    {
        $mine = Incident::factory()->create(['title' => 'My report', 'reported_by_id' => $this->reporter->id]);
        $other = Incident::factory()->create(['title' => 'Someone else’s report']);

        $this->actingAs($this->reporter)->get(route('incidents.index'))->assertSee('My report')->assertDontSee('Someone else’s report');
        $this->get(route('incidents.show', $other))->assertNotFound();
        $this->post(route('incidents.notes.store', $other), ['body' => 'x'])->assertNotFound();
        $this->patch(route('incidents.update', $mine), ['status' => 'closed'])->assertForbidden();

        $this->actingAs($this->investigator)->get(route('incidents.index'))->assertSee('My report')->assertSee('Someone else’s report');
    }

    public function test_investigating_and_closing_is_logged_and_closing_needs_an_outcome(): void
    {
        $incident = Incident::factory()->create(['reported_by_id' => $this->reporter->id]);
        $this->actingAs($this->investigator);

        $this->patch(route('incidents.update', $incident), ['status' => 'investigating', 'severity' => 'high', 'owner_id' => $this->investigator->id])
            ->assertSessionHas('status', 'Incident updated.');
        $this->patch(route('incidents.update', $incident), ['status' => 'closed', 'outcome' => ''])
            ->assertSessionHasErrors(['outcome' => 'Write what was found and done before closing the incident.']);
        $this->patch(route('incidents.update', $incident), ['status' => 'closed', 'outcome' => 'Rack bolted to the floor.']);

        $incident->refresh();
        $this->assertTrue($incident->isClosed());
        $this->assertNotNull($incident->closed_at);
        $this->get(route('incidents.show', $incident))->assertSeeInOrder([
            'Rack bolted to the floor.',
            'changed the status from Open to Investigating',
            'changed the severity from Low to High',
            'made Derek Lamar the investigator',
            'changed the status from Investigating to Closed',
            'updated the outcome',
        ]);

        $this->get(route('incidents.index'))->assertDontSee('#'.$incident->id.' ');
        $this->get(route('incidents.index', ['tab' => 'closed']))->assertSee('#'.$incident->id.' ');

        $this->patch(route('incidents.update', $incident), ['status' => 'open']);
        $this->assertNull($incident->fresh()->closed_at);
    }

    public function test_the_list_filters_and_counts_days_since_the_last_injury(): void
    {
        Incident::factory()->create(['title' => 'Cut hand', 'type' => 'injury', 'severity' => 'medium', 'occurred_at' => '2026-11-20 14:00:00']);
        Incident::factory()->create(['title' => 'Gate left open', 'type' => 'security', 'severity' => 'critical', 'location' => 'North gate']);

        $this->actingAs($this->investigator)->get(route('incidents.index'))->assertSee('14')->assertSee('days since the last injury');
        $this->get(route('incidents.index', ['type' => 'security']))->assertSee('Gate left open')->assertDontSee('Cut hand');
        $this->get(route('incidents.index', ['severity' => 'medium']))->assertSee('Cut hand')->assertDontSee('Gate left open');
        $this->get(route('incidents.index', ['q' => 'north']))->assertSee('Gate left open')->assertDontSee('Cut hand');
    }

    public function test_the_page_needs_the_incidents_permission(): void
    {
        Tag::everyone()->update(['permissions' => []]);

        $this->actingAs(User::factory()->create())->get(route('incidents.index'))->assertForbidden();
        $this->post(route('incidents.store'), [])->assertForbidden();
    }
}
