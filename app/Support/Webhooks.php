<?php

namespace App\Support;

use App\Models\Incident;
use App\Models\Ticket;
use App\Models\Webhook;
use App\Services\Workflows\HostResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Posts events to the webhooks set up for them, after the response so
 * nobody waits. Each post is JSON with the event and its record, and an
 * `X-FortVale-Signature` header: "sha256=" and the HMAC-SHA256 of the body
 * with the webhook's secret. Only public internet addresses are posted to.
 */
class Webhooks
{
    public function __construct(private HostResolver $resolver) {}

    public function incident(string $event, Incident $incident): void
    {
        $this->fire($event, [
            'id' => $incident->id, 'title' => $incident->title, 'type' => $incident->type, 'severity' => $incident->severity,
            'status' => $incident->status, 'location' => $incident->location, 'occurred_at' => $incident->occurred_at?->toIso8601String(),
            'url' => AppUrl::route('incidents.show', ['incident' => $incident->id]),
        ]);
    }

    public function ticket(string $event, Ticket $ticket): void
    {
        $this->fire($event, [
            'id' => $ticket->id, 'subject' => $ticket->subject, 'status' => $ticket->status->value, 'priority' => $ticket->priority->value,
            'category' => $ticket->category, 'url' => AppUrl::route('tickets.show', ['ticket' => $ticket->id]),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function fire(string $event, array $data): void
    {
        $webhooks = Webhook::where('active', true)->get()->filter->wants($event);
        if ($webhooks->isEmpty()) {
            return;
        }
        $body = $this->body($event, $data);
        defer(function () use ($webhooks, $event, $body): void {
            foreach ($webhooks as $webhook) {
                $this->deliver($webhook, $event, $body);
            }
        });
    }

    /**
     * Posts a test event straight away and says how it went.
     */
    public function ping(Webhook $webhook): bool
    {
        return $this->deliver($webhook, 'ping', $this->body('ping', ['message' => 'This is a test from Fort Vale.']));
    }

    public function deliver(Webhook $webhook, string $event, string $body): bool
    {
        $url = (string) $webhook->url;
        $host = (string) parse_url($url, PHP_URL_HOST);
        $address = $this->resolver->publicAddress($host);
        $status = null;
        $error = null;
        if ($address === null) {
            $error = "{$host} isn’t a public internet address.";
        } else {
            try {
                $response = Http::timeout(10)->withoutRedirecting()->withOptions(HostResolver::pinnedTo($url, $address))
                    ->withHeaders([
                        'X-FortVale-Event' => $event,
                        'X-FortVale-Signature' => 'sha256='.hash_hmac('sha256', $body, (string) $webhook->secret),
                        'User-Agent' => 'FortVale-Webhooks/1',
                    ])
                    ->withBody($body, 'application/json')->post($url);
                $status = $response->status();
                $error = $response->successful() ? null : "The address answered {$status}.";
            } catch (ConnectionException $exception) {
                $error = Str::limit('Couldn’t connect: '.$exception->getMessage(), 190);
            }
        }

        $failures = $error === null ? 0 : $webhook->failures + 1;
        $webhook->forceFill([
            'last_sent_at' => now(), 'last_status' => $status, 'last_error' => $error, 'failures' => $failures,
            'active' => $webhook->active && $failures < Webhook::MAX_FAILURES,
        ])->save();

        return $error === null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function body(string $event, array $data): string
    {
        return (string) json_encode(['id' => (string) Str::uuid(), 'event' => $event, 'sent_at' => now()->toIso8601String(), 'data' => $data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
