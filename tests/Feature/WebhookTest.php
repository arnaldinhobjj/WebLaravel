<?php

namespace Tests\Feature;

use App\Enums\TicketStatus;
use App\Models\Incident;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Workflows\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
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
}
