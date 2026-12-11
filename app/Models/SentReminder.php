<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A note that a due-date reminder went out, so the daily run sends each one
 * once. Notes are kept for a little over a year: most reminder keys carry the
 * due date, and the rest are for things that are settled long before then.
 */
class SentReminder extends Model
{
    use MassPrunable;

    /** How long a note is kept, in days. */
    public const KEEP_DAYS = 400;

    public $timestamps = false;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /**
     * @return Builder<SentReminder>
     */
    public function prunable(): Builder
    {
        return static::where('sent_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
