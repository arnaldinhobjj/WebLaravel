<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A webhook post that didn't get through, waiting to be sent again. The
 * body is kept as first sent, so the receiver sees the same event id and
 * can ignore a post it already has. It's encrypted, since it can name people.
 */
#[Fillable(['webhook_id', 'event', 'body', 'attempts', 'retry_at'])]
class WebhookRetry extends Model
{
    /**
     * Minutes to wait before each retry, after the first post failed: the
     * last is about a day and a half after the event. Then it's given up.
     *
     * @var list<int>
     */
    public const WAIT_MINUTES = [5, 30, 120, 360, 1440];

    /** Days a post is kept while its webhook is off, to send if it's turned back on. */
    public const KEEP_DAYS = 3;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['webhook_id' => 'integer', 'body' => 'encrypted', 'attempts' => 'integer', 'retry_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Webhook, $this>
     */
    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    /**
     * When to try again after this many failed posts, or null to give up.
     */
    public static function nextTryAfter(int $failedPosts): ?Carbon
    {
        $wait = self::WAIT_MINUTES[$failedPosts - 1] ?? null;

        return $wait === null ? null : now()->addMinutes($wait);
    }
}
