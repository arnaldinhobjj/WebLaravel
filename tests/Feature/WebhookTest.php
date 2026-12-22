<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionTemplate;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Visitor;
use App\Models\Webhook;
use App\Models\WebhookRetry;
use App\Models\WorkPermit;
use App\Services\Workflows\HostResolver;
use App\Support\VisitorKiosk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutDefer();
        $this->app->instance(HostResolver::class, new class extends HostResolver
        {
            public function addresses(string $host): array
            {
                return ['hooks.example.com' => ['93.184.216.34'], 'intranet.example.com' => ['10.0.0.5']][$host] ?? [];
            }
        });
    }

    public function test_an_admin_adds_a_webhook_and_events_are_posted_signed(): void
    {
        Http::fake(['https://hooks.example.com/*' => Http::response('ok')]);
        $admin = User::factory()->withPermissions('webhooks.manage')->create();

        $this->actingAs($admin)->get(route('webhooks.index'))->assertOk()->assertSee('A ticket is resolved or closed');
        $this->post(route('webhooks.store'), ['name' => 'Safety channel', 'url' => 'http://hooks.example.com/in', 'events' => ['incident.reported']])
            ->assertSessionHasErrors(['url' => 'Give a full address starting with https://.']);
        $this->post(route('webhooks.store'), ['name' => 'Safety channel', 'url' => 'https://hooks.example.com/in/secret-key', 'events' => ['incident.reported', 'ticket.closed']])
            ->assertRedirect(route('webhooks.index'));
        $webhook = Webhook::sole();
        $this->assertStringStartsWith('whsec_', $webhook->secret);
        $this->assertNotSame($webhook->secret, $webhook->getRawOriginal('secret'));
        $this->get(route('webhooks.index'))->assertSee($webhook->secret)->assertSee('hooks.example.com');
        $this->get(route('webhooks.index'))->assertDontSee($webhook->secret)->assertDontSee('secret-key');

        $incident = Incident::factory()->create(['title' => 'Slip in the yard', 'status' => 'open']);
        $incident->update(['status' => 'closed']);
        $ticket = Ticket::factory()->create();
        $ticket->update(['status' => TicketStatus::Resolved]);
        $ticket->update(['status' => TicketStatus::Closed]);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) use ($webhook, $incident): bool {
            $body = json_decode($request->body(), true);

            return $request->url() === 'https://hooks.example.com/in/secret-key'
                && $request->header('X-FortVale-Event')[0] === 'incident.reported'
                && $request->header('X-FortVale-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), $webhook->secret)
                && $body['data']['id'] === $incident->id && $body['data']['title'] === 'Slip in the yard';
        });
        Http::assertSent(fn (Request $request): bool => $request->header('X-FortVale-Event')[0] === 'ticket.closed'
            && json_decode($request->body(), true)['data']['status'] === 'resolved');
        $this->assertSame([200, null, 0], [$webhook->fresh()->last_status, $webhook->fresh()->last_error, $webhook->fresh()->failures]);

        $this->post(route('webhooks.test', $webhook))->assertSessionHas('status', 'The test reached hooks.example.com.');
        Http::assertSent(fn (Request $request): bool => $request->header('X-FortVale-Event')[0] === 'ping');
    }

    public function test_private_addresses_are_refused_and_a_failing_webhook_is_switched_off(): void
    {
        Http::fake(['https://hooks.example.com/*' => Http::response('nope', 500)]);
        $admin = User::factory()->withPermissions('webhooks.manage')->create();
        $inside = Webhook::create(['name' => 'Inside', 'url' => 'https://intranet.example.com/hook', 'events' => ['incident.reported'], 'active' => true]);

        $this->actingAs($admin)->post(route('webhooks.test', $inside))->assertSessionHas('status', 'The test didn’t get through: intranet.example.com isn’t a public internet address.');
        Http::assertNothingSent();

        $failing = Webhook::create(['name' => 'Failing', 'url' => 'https://hooks.example.com/hook', 'events' => ['incident.reported'], 'active' => true]);
        $failing->forceFill(['failures' => Webhook::MAX_FAILURES - 1])->save();
        $inside->update(['active' => false]);
        Incident::factory()->create();
        $this->assertSame([false, Webhook::MAX_FAILURES, 'The address answered 500.'], [$failing->fresh()->active, $failing->fresh()->failures, $failing->fresh()->last_error]);

        Incident::factory()->create();
        Http::assertSentCount(1);

        $this->put(route('webhooks.update', $failing), ['events' => ['incident.closed'], 'active' => 1])->assertSessionHas('status', 'Saved Failing.');
        $this->assertSame([true, 0, ['incident.closed']], [$failing->fresh()->active, $failing->fresh()->failures, $failing->fresh()->events]);
    }

    public function test_only_people_allowed_manage_webhooks(): void
    {
        $webhook = Webhook::create(['name' => 'X', 'url' => 'https://hooks.example.com/x', 'events' => ['ticket.created'], 'active' => true]);
        $this->actingAs(User::factory()->create());

        $this->get(route('webhooks.index'))->assertForbidden();
        $this->post(route('webhooks.store'), ['name' => 'Y', 'url' => 'https://hooks.example.com/y', 'events' => ['ticket.created']])->assertForbidden();
        $this->post(route('webhooks.test', $webhook))->assertForbidden();
        $this->delete(route('webhooks.destroy', $webhook))->assertForbidden();
    }

    public function test_permits_approved_visitors_arriving_and_failed_inspections_are_posted(): void
    {
        Mail::fake();
        Http::fake(['https://hooks.example.com/*' => Http::response('ok')]);
        $webhook = Webhook::create(['name' => 'Site', 'url' => 'https://hooks.example.com/site', 'events' => ['permit.approved', 'visitor.arrived', 'inspection.failed'], 'active' => true]);
        $older = Webhook::create(['name' => 'Older', 'url' => 'https://hooks.example.com/older', 'events' => ['incident.reported', 'ticket.created', 'ticket.closed', 'incident.closed'], 'active' => true]);
        $me = User::factory()->withPermissions('work_permits.view', 'work_permits.approve', 'visitors.view', 'visitors.edit', 'inspections.view', 'inspections.create', 'inspections.edit', 'webhooks.manage')->create();

        $this->actingAs($me)->get(route('webhooks.index'))->assertOk()->assertSee('A work permit is approved')->assertSee('A visitor arrives');

        $rejected = WorkPermit::factory()->create(['starts_at' => now()->addHour(), 'ends_at' => now()->addHours(5)]);
        $this->post(route('permits.decide', $rejected), ['decision' => 'reject', 'decision_note' => 'No fire watch'])->assertSessionHasNoErrors();
        $permit = WorkPermit::factory()->create(['starts_at' => now()->addHour(), 'ends_at' => now()->addHours(5)]);
        $this->post(route('permits.decide', $permit), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $visitor = Visitor::factory()->create(['name' => 'Sam Supplier', 'arrived_at' => null, 'host_id' => $me->id]);
        $this->post(route('visitors.sign-in', $visitor))->assertSessionHasNoErrors();
        $this->post(route('visitors.sign-in', $visitor));
        $this->post(route('kiosk.sign-in', VisitorKiosk::makeToken()), ['name' => 'Jo Walk-in', 'host' => $me->name])->assertSessionHasNoErrors();

        $template = InspectionTemplate::factory()->create(['items' => ['Guard fitted', 'Floor clear']]);
        foreach (['pass' => 'Packing bench', 'fail' => 'Loading bay'] as $result => $location) {
            $inspection = Inspection::start($template, $me, ['location' => $location]);
            [$first, $second] = $inspection->items()->get()->all();
            $this->put(route('inspections.update', $inspection), ['finish' => 1, 'items' => [
                $first->id => ['result' => 'pass'], $second->id => ['result' => $result, 'note' => 'Oil spill'],
            ]])->assertSessionHasNoErrors();
        }

        $sent = Http::recorded()->map(fn (array $pair): array => [$pair[0]->header('X-FortVale-Event')[0], json_decode($pair[0]->body(), true)['data']]);
        $this->assertSame(['permit.approved', 'visitor.arrived', 'visitor.arrived', 'inspection.failed'], $sent->pluck(0)->all());
        $this->assertSame([$permit->id, $permit->reference()], [$sent[0][1]['id'], $sent[0][1]['reference']]);
        $this->assertSame(['Sam Supplier', $me->name], [$sent[1][1]['name'], $sent[1][1]['host']]);
        $this->assertNotNull($sent[1][1]['arrived_at']);
        $this->assertSame('Jo Walk-in', $sent[2][1]['name']);
        $this->assertSame([$inspection->id, 1], [$sent[3][1]['id'], $sent[3][1]['failed_items']]);
        $this->assertStringContainsString('Loading bay', $sent[3][1]['where']);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/older'));
        $this->assertSame([], array_values(array_intersect($older->fresh()->events, ['permit.approved', 'visitor.arrived', 'inspection.failed'])));
        $this->assertSame(0, $webhook->fresh()->failures);
    }

    public function test_a_failed_post_is_tried_again_later_until_it_gets_through_or_runs_out(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        Http::fake(['https://hooks.example.com/*' => Http::sequence()->push('down', 503)->push('down', 503)->push('ok', 200)->whenEmpty(Http::response('down', 503))]);
        $webhook = Webhook::create(['name' => 'Flaky', 'url' => 'https://hooks.example.com/flaky', 'events' => ['incident.reported'], 'active' => true]);

        Incident::factory()->create(['title' => 'Slip in the yard']);
        $retry = WebhookRetry::sole();
        $this->assertSame([1, '2026-12-16 09:05:00', 1], [$retry->attempts, $retry->retry_at->toDateTimeString(), $webhook->fresh()->failures]);

        $this->artisan('webhooks:retry')->expectsOutput('Delivered 0, failed again 0, gave up on 0.');
        Http::assertSentCount(1);

        $this->travelTo('2026-12-16 09:05:00');
        $this->artisan('webhooks:retry')->expectsOutput('Delivered 0, failed again 1, gave up on 0.');
        $this->assertSame([2, '2026-12-16 09:35:00'], [$retry->fresh()->attempts, $retry->fresh()->retry_at->toDateTimeString()]);
        // Retries don't count toward switching a webhook off.
        $this->assertSame([1, 'The address answered 503.'], [$webhook->fresh()->failures, $webhook->fresh()->last_error]);

        $this->travelTo('2026-12-16 09:35:00');
        $this->artisan('webhooks:retry')->expectsOutput('Delivered 1, failed again 0, gave up on 0.');
        $this->assertSame(0, WebhookRetry::count());
        $this->assertSame([0, null], [$webhook->fresh()->failures, $webhook->fresh()->last_error]);
        $this->assertCount(1, Http::recorded()->map(fn (array $pair): string => $pair[0]->body())->unique(), 'Every retry sends the same body, with the same event id.');

        $admin = User::factory()->withPermissions('webhooks.manage')->create();
        Incident::factory()->create();
        $this->actingAs($admin)->get(route('webhooks.index'))->assertSee('1 post waiting to be tried again.');
        foreach (WebhookRetry::WAIT_MINUTES as $minutes) {
            $this->travel($minutes)->minutes();
            $this->artisan('webhooks:retry');
        }
        $this->assertSame(0, WebhookRetry::count());
        Http::assertSentCount(3 + 1 + count(WebhookRetry::WAIT_MINUTES));
    }

    public function test_posts_wait_while_a_webhook_is_off_and_one_broken_webhook_does_not_hold_up_the_rest(): void
    {
        $this->travelTo('2026-12-16 09:00:00');
        Http::fake(['https://hooks.example.com/*' => Http::response('ok')]);
        $admin = User::factory()->withPermissions('webhooks.manage')->create();
        $make = fn (string $name): Webhook => Webhook::create(['name' => $name, 'url' => 'https://hooks.example.com/'.$name, 'events' => ['incident.reported'], 'active' => true]);
        $wait = fn (Webhook $webhook, string $event = 'incident.reported') => WebhookRetry::create(['webhook_id' => $webhook->id, 'event' => $event, 'body' => '{}', 'attempts' => 1, 'retry_at' => now()]);
        [$broken, $off, $healthy] = [$make('broken'), $make('off'), $make('healthy')];
        DB::connection($broken->getConnectionName())->table('webhooks')->where('id', $broken->id)->update(['secret' => 'not encrypted']);
        $off->update(['active' => false]);
        [$brokenRetry, $offRetry] = [$wait($broken), $wait($off)];
        $wait($healthy);
        $wait($healthy, 'ticket.created');

        $this->artisan('webhooks:retry')->expectsOutput('Delivered 1, failed again 1, gave up on 1.');
        $this->assertSame([2, 1], [$brokenRetry->fresh()->attempts, $offRetry->fresh()->attempts]);
        $this->actingAs($admin)->get(route('webhooks.index'))->assertSee('if you turn it back on within 3 days')->assertDontSee('scheduler may not be running');

        // The broken webhook's secret can't be read, but the ones after it still hear of new events.
        Incident::factory()->create(['title' => 'Blocked fire exit']);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://hooks.example.com/healthy' && str_contains($request->body(), 'Blocked fire exit'));
        $this->assertSame([$broken->id, $broken->id], WebhookRetry::where('webhook_id', '!=', $off->id)->pluck('webhook_id')->all());
        WebhookRetry::latest('id')->first()->delete();

        $this->travel(2)->days();
        $this->get(route('webhooks.index'))->assertSee('scheduler may not be running');
        $this->put(route('webhooks.update', $off), ['events' => ['incident.reported'], 'active' => 1])->assertSessionHasNoErrors();
        $this->artisan('webhooks:retry')->expectsOutput('Delivered 1, failed again 1, gave up on 0.');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://hooks.example.com/off');

        // Turned on again with old posts waiting: the scheduler is running, so there's no warning.
        $wait($off)->update(['retry_at' => now()->subHours(2)]);
        $this->get(route('webhooks.index'))->assertDontSee('scheduler may not be running');
        $off->update(['active' => false]);
        $this->travel(WebhookRetry::KEEP_DAYS)->days();
        $this->travel(1)->minutes();
        $this->artisan('webhooks:retry')->expectsOutput('Delivered 0, failed again 0, gave up on 2.');
    }

    public function test_a_webhook_that_is_down_with_many_posts_waiting_does_not_crowd_out_the_others(): void
    {
        Http::fake(['https://hooks.example.com/down' => Http::response('down', 503), 'https://hooks.example.com/healthy' => Http::response('ok')]);
        $make = fn (string $name): Webhook => Webhook::create(['name' => $name, 'url' => 'https://hooks.example.com/'.$name, 'events' => ['incident.reported'], 'active' => true]);
        [$down, $healthy] = [$make('down'), $make('healthy')];
        $post = ['event' => 'incident.reported', 'body' => '{}', 'attempts' => 1];
        $down->retries()->createMany(array_fill(0, 201, $post + ['retry_at' => now()->subHour()]));
        $healthy->retries()->create($post + ['retry_at' => now()]);

        $this->artisan('webhooks:retry')->expectsOutput('Delivered 1, failed again 1, gave up on 0.');

        Http::assertSentCount(2);
        $this->assertSame([201, 0], [$down->retries()->count(), $healthy->retries()->count()]);
    }

    public function test_a_failed_follow_up_question_counts_as_a_failed_inspection(): void
    {
        Http::fake(['https://hooks.example.com/*' => Http::response('ok')]);
        Webhook::create(['name' => 'Site', 'url' => 'https://hooks.example.com/site', 'events' => ['inspection.failed'], 'active' => true]);
        $me = User::factory()->withPermissions('inspections.view', 'inspections.create', 'inspections.edit')->create();
        // Earlier items, so ids and positions differ.
        Inspection::start(InspectionTemplate::factory()->create(), $me);
        $inspection = Inspection::start(InspectionTemplate::factory()->create(['items' => ['Guard fitted', '> pass: Guard locked']]), $me);
        [$main, $followUp] = $inspection->items()->get()->all();

        $this->actingAs($me)->put(route('inspections.update', $inspection), ['finish' => 1, 'items' => [
            $main->id => ['result' => 'pass'], $followUp->id => ['result' => 'fail', 'note' => 'Lock missing'],
        ]])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request): bool => json_decode($request->body(), true)['data']['failed_items'] === 1);
    }
}
