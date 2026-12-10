<?php

namespace Tests\Feature;

use App\Models\ServiceOutage;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ServiceOutageTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_reports_an_outage_it_posts_updates_and_resolves_it_with_the_cause(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $it = User::factory()->withPermissions('outages.view', 'outages.create', 'outages.manage')->create(['name' => 'Sam Okafor']);
        $otherIt = User::factory()->withPermissions('outages.view', 'outages.manage')->create();
        $staff = User::factory()->withPermissions('outages.view', 'outages.create')->create(['name' => 'Priya Natarajan']);
        $colleague = User::factory()->withPermissions('outages.view', 'outages.create')->create();

        $this->actingAs($staff)->get(route('outages.index'))->assertSee('Everything is working, as far as IT know.');
        $this->post(route('outages.store'), ['service' => 'Email', 'impact' => 'down', 'summary' => 'Can’t send', 'started_at' => '2026-12-10T10:30'])
            ->assertSessionHasErrors(['started_at' => 'That time hasn’t come yet.']);
        $this->post(route('outages.store'), ['service' => 'Email', 'impact' => 'down', 'summary' => 'Can’t send', 'started_at' => '2026-12-01T09:00'])
            ->assertSessionHasErrors(['started_at' => 'Only outages from the last 7 days can be logged.']);
        $this->post(route('outages.store'), ['service' => ' Email ', 'impact' => 'down', 'summary' => 'Can’t send or receive.', 'started_at' => '2026-12-10T09:15'])
            ->assertSessionHas('status', 'Reported. IT have been told; updates appear here.');
        $outage = ServiceOutage::sole();
        $this->assertSame('Email', $outage->service);
        foreach ([$it, $otherIt] as $person) {
            $this->assertSame('Outage reported: Email — Down. Can’t send or receive. Reported by Priya Natarajan.', $person->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->sole());
        }

        // A second report of the same service points at the one already open.
        $this->actingAs($colleague)->post(route('outages.store'), ['service' => 'email', 'impact' => 'degraded', 'summary' => 'Slow', 'started_at' => '2026-12-10T09:50'])
            ->assertRedirect(route('outages.show', $outage))->assertSessionHas('status', 'IT already know Email isn’t working. Updates appear here.');
        $this->assertSame(1, ServiceOutage::count());

        // Only IT post updates and close it.
        $this->post(route('outages.update', $outage), ['body' => 'Looking', 'impact' => 'down'])->assertForbidden();
        $this->actingAs($it)->post(route('outages.update', $outage), ['body' => '', 'impact' => 'down'])
            ->assertSessionHasErrors(['body' => 'Say what’s happening.'], errorBag: 'update');
        $this->post(route('outages.update', $outage), ['body' => 'Mail provider confirms a regional fault; sending works again, receiving is slow.', 'impact' => 'degraded'])
            ->assertSessionHas('status', 'Update posted.');
        $this->assertSame('degraded', $outage->fresh()->impact);
        $this->assertSame('Update on Email — Mail provider confirms a regional fault; sending works again, receiving is slow.', $staff->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->sole());
        $this->actingAs($colleague)->get(route('outages.index'))->assertSeeInOrder(['Down now', '0', 'Slow or partly working', '1', 'Email', 'Can’t send or receive.', 'Slow or partly working', '10 Dec 2026 09:15', 'receiving is slow', '45 min so far']);

        $this->actingAs($it)->post(route('outages.resolve', $outage), ['resolved_at' => '2026-12-10T09:00', 'cause' => ''])
            ->assertSessionHasErrors(['resolved_at' => 'It can’t have come back before it went down (10 Dec 09:15).', 'cause' => 'Say what caused it and what fixed it.'], errorBag: 'resolve');
        $this->post(route('outages.resolve', $outage), ['resolved_at' => '2026-12-10T10:00', 'cause' => 'Regional fault at the mail provider.'])
            ->assertSessionHas('status', 'Resolved after 45 min.');
        $this->post(route('outages.resolve', $outage), ['resolved_at' => '2026-12-10T10:00', 'cause' => 'Again'])->assertStatus(409);
        $this->post(route('outages.update', $outage), ['body' => 'Late', 'impact' => 'down'])->assertStatus(409);
        $this->assertContains('Email is working again — Regional fault at the mail provider.', $staff->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        // A report that wasn't an outage doesn't count against the service.
        $this->actingAs($colleague)->post(route('outages.store'), ['service' => 'VPN', 'impact' => 'down', 'summary' => 'Can’t connect', 'started_at' => '2026-12-10T08:00']);
        $vpn = ServiceOutage::where('service', 'VPN')->sole();
        $this->actingAs($otherIt)->post(route('outages.dismiss', $vpn), ['cause' => ''])->assertSessionHasErrors(['cause' => 'Say why it wasn’t an outage, e.g. “Password expired”.'], errorBag: 'dismiss');
        $this->post(route('outages.dismiss', $vpn), ['cause' => 'Password expired.'])->assertSessionHas('status', 'Closed as not an outage. It won’t count against VPN.');

        $this->actingAs($staff)->get(route('outages.index', ['tab' => 'past']))->assertSeeInOrder(['Email', 'Slow or partly working', '45 min', 'VPN', 'Not an outage']);
        // Down the whole 45 min (the update saying it was only slow came as it was resolved), 1 outage, 45 of 43,200 min down; VPN doesn't appear.
        $this->get(route('outages.index'))->assertSeeInOrder(['Last 30 days', 'Email', '1', '45 min', '—', '99.90%'])->assertDontSee('VPN</td>', false);
        $this->get(route('outages.show', $outage))->assertSeeInOrder(['Working again', 'Started', '10 Dec 2026 09:15', 'Back', '10 Dec 2026 10:00 (45 min)', 'Cause', 'Regional fault', 'Reported by', 'Priya Natarajan', 'Updates', 'Sam Okafor', 'receiving is slow'])
            ->assertDontSee('Post an update');
    }

    public function test_two_reports_of_one_service_at_the_same_moment_open_one_outage(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $this->actingAs(User::factory()->withPermissions('outages.view', 'outages.create', 'outages.manage')->create());
        $other = null;
        // The other report is saved just after this one looked for an open outage and found none.
        DB::connection((new ServiceOutage)->getConnectionName())->listen(function (QueryExecuted $query) use (&$other): void {
            if ($other === null && preg_match('/^select\b.*\bservice_outages\b/i', $query->sql) === 1) {
                $other = false;
                $other = ServiceOutage::create(['service' => 'Email', 'impact' => 'down', 'summary' => 'No mail', 'started_at' => '2026-12-10 09:50:00', 'status' => 'open']);
            }
        });

        $this->post(route('outages.store'), ['service' => 'email', 'impact' => 'down', 'summary' => 'Outlook says disconnected', 'started_at' => '2026-12-10T09:55'])
            ->assertRedirect(route('outages.show', $other))->assertSessionHas('status', 'IT already know Email isn’t working. Updates appear here.');
        $this->assertSame(1, ServiceOutage::count());

        // Once it's closed, the service can be reported again.
        $this->post(route('outages.resolve', $other), ['resolved_at' => '2026-12-10T10:00', 'cause' => 'Provider fault.'])->assertSessionHas('status');
        $this->post(route('outages.store'), ['service' => 'Email', 'impact' => 'down', 'summary' => 'Down again', 'started_at' => '2026-12-10T10:00'])
            ->assertSessionHas('status', 'Reported. IT have been told; updates appear here.');
        $this->assertSame(['resolved', 'open'], ServiceOutage::orderBy('id')->pluck('status')->all());
    }

    public function test_availability_counts_only_the_time_a_service_was_down_in_the_last_30_days(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $viewer = User::factory()->withPermissions('outages.view')->create();
        // 3 hours down, of which the last hour falls inside the window; then 6 hours down and still going.
        ServiceOutage::create(['service' => 'WMS', 'impact' => 'down', 'summary' => 'Down', 'started_at' => '2026-11-10 10:00:00', 'resolved_at' => '2026-11-10 13:00:00', 'status' => 'resolved', 'cause' => 'Disk']);
        ServiceOutage::create(['service' => 'WMS', 'impact' => 'down', 'summary' => 'Down again', 'started_at' => '2026-12-10 06:00:00', 'status' => 'open']);
        ServiceOutage::create(['service' => 'Wi-Fi', 'impact' => 'down', 'summary' => 'Old', 'started_at' => '2026-10-01 06:00:00', 'resolved_at' => '2026-10-01 08:00:00', 'status' => 'resolved', 'cause' => 'AP']);

        $this->actingAs($viewer)->get(route('outages.index'))
            ->assertSeeInOrder(['Down now', '1', 'Last 30 days', 'WMS', '2', '7 h', '—', '99.03%'])
            ->assertDontSee('Wi-Fi</td>', false)
            ->assertDontSee('Report an outage');
        $this->post(route('outages.store'), ['service' => 'WMS', 'impact' => 'down', 'summary' => 'x', 'started_at' => '2026-12-10T11:00'])->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('outages.index'))->assertForbidden();
    }

    public function test_availability_keeps_the_time_down_after_the_impact_changes(): void
    {
        $this->travelTo('2026-12-10 06:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $it = User::factory()->withPermissions('outages.view', 'outages.create', 'outages.manage')->create();
        $this->actingAs($it)->post(route('outages.store'), ['service' => 'Email', 'impact' => 'down', 'summary' => 'Nothing sends', 'started_at' => '2026-12-10T06:00']);
        $outage = ServiceOutage::sole();

        $this->travelTo('2026-12-10 09:00:00');
        $this->post(route('outages.update', $outage), ['body' => 'Sending again, slowly.', 'impact' => 'degraded'])->assertSessionHas('status', 'Update posted.');
        $this->travelTo('2026-12-10 10:00:00');
        $this->post(route('outages.update', $outage), ['body' => 'Still slow.', 'impact' => 'degraded']);

        $this->travelTo('2026-12-10 12:00:00');
        // 3 hours down, then 3 hours slow: 180 of the window's 43,200 minutes down.
        $this->get(route('outages.index'))->assertOk()->assertSeeInOrder(['Last 30 days', 'Email', '1', '3 h', '3 h', '99.58%']);

        $this->travelTo('2026-12-10 13:00:00');
        $this->post(route('outages.update', $outage), ['body' => 'Down again.', 'impact' => 'down']);
        $this->travelTo('2026-12-10 14:00:00');
        $this->get(route('outages.index'))->assertOk()->assertSeeInOrder(['Last 30 days', 'Email', '1', '4 h', '4 h', '99.44%']);
    }
}
