<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The notifications table (the bell), for clearing out old notifications.
 * People's own notifications are still read through `$user->notifications()`.
 */
class BellNotification extends DatabaseNotification
{
    use MassPrunable;

    /** How long a read notification is kept, in days. */
    public const KEEP_READ_DAYS = 90;

    /** How long any notification is kept, read or not, in days. */
    public const KEEP_DAYS = 365;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return Builder<BellNotification>
     */
    public function prunable(): Builder
    {
        return static::where(fn (Builder $query) => $query
            ->where('created_at', '<', now()->subDays(self::KEEP_DAYS))
            ->orWhere(fn (Builder $query) => $query->whereNotNull('read_at')->where('read_at', '<', now()->subDays(self::KEEP_READ_DAYS))));
    }
}
