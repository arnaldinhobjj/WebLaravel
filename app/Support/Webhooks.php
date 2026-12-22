<?php

namespace App\Support;

use App\Models\Incident;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\Ticket;
use App\Models\Visitor;
use App\Models\Webhook;
use App\Models\WebhookRetry;
use App\Models\WorkPermit;
use App\Services\Workflows\HostResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Posts events to the webhooks set up for them, after the response so
 * nobody waits. Each post is JSON with the event and its record, and an
 * `X-FortVale-Signature` header: "sha256=" and the HMAC-SHA256 of the body
 * with the webhook's secret. Only public internet addresses are posted to.
 *
 * A post that fails is tried again later by `webhooks:retry`, which the
 * scheduler runs every minute: no queue worker is needed.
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

    public function permit(string $event, WorkPermit $permit): void
    {
        $this->fire($event, [
            'id' => $permit->id, 'reference' => $permit->reference(), 'type' => $permit->type, 'status' => $permit->status, 'place' => $permit->place(),
            'starts_at' => $permit->starts_at?->toIso8601String(), 'ends_at' => $permit->ends_at?->toIso8601String(),
            'url' => AppUrl::route('permits.show', ['permit' => $permit->id]),
        ]);
    }

    public function visitor(string $event, Visitor $visitor): void
    {
        $this->fire($event, [
            'id' => $visitor->id, 'name' => $visitor->name, 'company' => $visitor->company, 'host' => $visitor->host?->name,
            'arrived_at' => $visitor->arrived_at?->toIso8601String(), 'url' => AppUrl::route('visitors.index'),
        ]);
    }

    /**
     * An inspection that has just been finished, if anything in it failed.
     * Follow-up questions that weren't asked don't count.
     */
    public function inspectionFinished(Inspection $inspection): void
    {
        $items = $inspection->items()->get()->keyBy('id');
        $failed = $items->filter(fn (InspectionItem $item): bool => $item->isAsked($items) && $item->failed())->count();
        if ($failed === 0) {
            return;
        }
        $this->fire('inspection.failed', [
            'id' => $inspection->id, 'title' => $inspection->title, 'where' => $inspection->whereLabel(), 'failed_items' => $failed,
            'completed_at' => $inspection->completed_at?->toIso8601String(), 'url' => AppUrl::route('inspections.show', ['inspection' => $inspection->id]),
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
                if (! $this->deliver($webhook, $event, $body)) {
                    WebhookRetry::create(['webhook_id' => $webhook->id, 'event' => $event, 'body' => $body, 'attempts' => 1, 'retry_at' => WebhookRetry::nextTryAfter(1)]);
                }
            }
        });
    }

    /**
     * Sends again the posts whose wait is over. One that fails again waits
     * longer, until WebhookRetry::WAIT_MINUTES runs out and it's dropped.
     * While a webhook is off its posts wait, for up to
     * WebhookRetry::KEEP_DAYS, so an outage that switched it off doesn't
     * lose them. An event it no longer wants is dropped.
     *
     * @return array{delivered: int, failed: int, dropped: int}
     */
    public function retryDue(): array
    {
        $counts = ['delivered' => 0, 'failed' => 0, 'dropped' => WebhookRetry::where('created_at', '<', now()->subDays(WebhookRetry::KEEP_DAYS))->delete()];
        $due = WebhookRetry::with('webhook')->whereRelation('webhook', 'active', true)
            ->where('retry_at', '<=', now())->orderBy('retry_at')->orderBy('id')->limit(200)->get();
        foreach ($due as $retry) {
            if ($retry->webhook === null || ! $retry->webhook->wants($retry->event)) {
                $retry->delete();
                $counts['dropped']++;

                continue;
            }
            try {
                $delivered = $this->deliver($retry->webhook, $retry->event, $retry->body, countsTowardSwitchingOff: false);
            } catch (Throwable $exception) {
                // One webhook that can't be posted to mustn't hold up the rest.
                report($exception);
                $delivered = false;
            }
            if ($delivered) {
                $retry->delete();
                $counts['delivered']++;

                continue;
            }
            $next = WebhookRetry::nextTryAfter($retry->attempts + 1);
            if ($next === null) {
                $retry->delete();
                $counts['dropped']++;
            } else {
                $retry->update(['attempts' => $retry->attempts + 1, 'retry_at' => $next]);
                $counts['failed']++;
            }
        }

        return $counts;
    }

    /**
     * Posts a test event straight away and says how it went.
     */
    public function ping(Webhook $webhook): bool
    {
        return $this->deliver($webhook, 'ping', $this->body('ping', ['message' => 'This is a test from Fort Vale.']));
    }

    /**
     * Posts to one webhook and notes how it went. Retries don't count toward
     * switching a webhook off, or one event could use up its chances.
     */
    public function deliver(Webhook $webhook, string $event, string $body, bool $countsTowardSwitchingOff = true): bool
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

        $failures = $error === null ? 0 : $webhook->failures + ($countsTowardSwitchingOff ? 1 : 0);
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
