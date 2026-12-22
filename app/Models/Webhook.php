<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An address in another system that Fort Vale posts to when something
 * happens. Each post is signed with the webhook's secret, so the receiver
 * can tell it came from Fort Vale.
 */
#[Fillable(['name', 'url', 'events', 'active', 'created_by_id'])]
#[Hidden(['secret', 'url'])]
class Webhook extends Model
{
    /** @var array<string, string> */
    public const EVENTS = [
        'incident.reported' => 'An incident is reported',
        'incident.closed' => 'An incident is closed',
        'ticket.created' => 'A ticket is opened',
        'ticket.closed' => 'A ticket is resolved or closed',
        'permit.approved' => 'A work permit is approved',
        'visitor.arrived' => 'A visitor arrives',
        'inspection.failed' => 'An inspection is finished with failed items',
    ];

    /** After this many failed posts in a row, a webhook is switched off. Retries don't count. */
    public const MAX_FAILURES = 10;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'url' => 'encrypted', 'secret' => 'encrypted', 'events' => 'array', 'active' => 'boolean',
            'created_by_id' => 'integer', 'last_sent_at' => 'datetime', 'last_status' => 'integer', 'failures' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Webhook $webhook): void {
            $webhook->secret ??= 'whsec_'.Str::random(40);
        });
    }

    /**
     * Posts waiting to be sent again.
     *
     * @return HasMany<WebhookRetry, $this>
     */
    public function retries(): HasMany
    {
        return $this->hasMany(WebhookRetry::class);
    }

    /**
     * Whether it posts for this event.
     */
    public function wants(string $event): bool
    {
        return $this->active && in_array($event, (array) $this->events, true);
    }

    /**
     * The host, to show without the rest of the address (which can hold a key).
     */
    public function host(): string
    {
        return (string) parse_url((string) $this->url, PHP_URL_HOST);
    }
}
