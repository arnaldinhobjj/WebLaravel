<?php

namespace Tests\Feature;

use App\Models\AlarmActivation;
use App\Models\Building;
use App\Models\ChangeRequest;
use App\Models\ContractorVisit;
use App\Models\DeliveryDiscrepancy;
use App\Models\Incident;
use App\Models\KbArticle;
use App\Models\LockupCheck;
use App\Models\MaintenanceTask;
use App\Models\ServiceOutage;
use App\Models\Supplier;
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

    public function test_the_feed_adds_lock_ups_alarms_contractors_deliveries_changes_outages_and_articles(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $me = User::factory()->withPermissions('lockups.view', 'alarms.view', 'contractors.view', 'discrepancies.view', 'changes.view', 'outages.view', 'knowledge_base.view')
            ->create(['name' => 'Alex Morgan']);
        $sam = User::factory()->create(['name' => 'Sam Patel']);
        $building = Building::factory()->create(['name' => 'North Depot']);

        LockupCheck::create(['building_id' => $building->id, 'checked_by_id' => $sam->id, 'checked_at' => '2026-12-03 19:00', 'alarm_set' => false, 'problems' => 1]);
        AlarmActivation::create(['building_id' => $building->id, 'activated_at' => '2026-12-04 02:10', 'zone' => 'Goods in', 'cause' => 'false_alarm']);
        ContractorVisit::create(['company' => 'Brightwire', 'contact_name' => 'Kim Lee', 'headcount' => 2, 'work' => 'Rewire lighting', 'building_id' => $building->id, 'signed_in_at' => '2026-12-04 08:00', 'signed_out_at' => '2026-12-04 09:15']);
        DeliveryDiscrepancy::create(['supplier_id' => Supplier::factory()->create(['name' => 'Acme Packaging'])->id, 'received_on' => '2026-12-04', 'kind' => 'damaged', 'item' => 'Pallet wrap', 'status' => 'open', 'recorded_by_id' => $sam->id]);
        $change = ChangeRequest::create(['title' => 'Firewall upgrade', 'system' => 'Network', 'kind' => 'normal', 'description' => 'Upgrade', 'reason' => 'Support ends', 'risk' => 'medium', 'impact' => 'Short drop',
            'starts_at' => '2026-12-05 20:00', 'ends_at' => '2026-12-05 22:00', 'requested_by_id' => $sam->id, 'status' => 'approved', 'decided_by_id' => $me->id, 'decided_at' => '2026-12-04 09:40']);
        // It went down, then an update said it was only slow: the feed says how it started.
        $outage = ServiceOutage::create(['service' => 'Email', 'impact' => 'degraded', 'initial_impact' => 'down', 'summary' => 'No mail in or out', 'started_at' => '2026-12-04 07:00', 'resolved_at' => '2026-12-04 07:45', 'status' => 'resolved', 'reported_by_id' => $sam->id]);
        $outage->updates()->create(['body' => 'Provider is on it', 'impact' => 'degraded', 'posted_by_id' => $sam->id]);
        KbArticle::create(['title' => 'Booking a pool car', 'category' => 'Fleet', 'body' => 'How to', 'is_published' => true, 'author_id' => $sam->id, 'published_at' => '2026-12-04 09:50']);
        KbArticle::create(['title' => 'Draft article', 'category' => 'Fleet', 'body' => 'Not yet', 'is_published' => false, 'author_id' => $sam->id, 'published_at' => '2026-12-04 09:55']);
        AlarmActivation::create(['building_id' => $building->id, 'activated_at' => '2026-11-01 02:10', 'zone' => 'Old zone', 'cause' => 'test']);

        $this->actingAs($me)->get(route('activity.index'))->assertOk()
            ->assertSeeInOrder(['Today', 'Sam Patel', 'published an article', 'Booking a pool car', 'Alex Morgan', 'approved', "{$change->reference()} Firewall upgrade",
                'Kim Lee (Brightwire)', 'signed out', 'Kim Lee (Brightwire)', 'signed in (Rewire lighting)', 'Email', 'is back up', 'Email', 'went down', 'No mail in or out',
                'The alarm', 'went off in Goods in (false alarm)', 'North Depot', 'Yesterday', 'Sam Patel', 'locked up without setting the alarm, found 1 problem'])
            ->assertSee('logged damaged: Pallet wrap')->assertSee('Acme Packaging')
            ->assertSee('posted an update')->assertSee('raised a change to Network')
            ->assertDontSee('Draft article')->assertDontSee('Old zone');

        $this->get(route('activity.index', ['kind' => 'outages']))->assertSee('went down')->assertDontSee('Booking a pool car');
    }
}
