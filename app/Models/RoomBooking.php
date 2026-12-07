<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A room booked by someone for a stretch of one day.
 */
#[Fillable(['room_id', 'user_id', 'title', 'starts_at', 'ends_at', 'series_id'])]
class RoomBooking extends Model
{
    /** Bookings are made in steps of this many minutes. */
    public const STEP_MINUTES = 15;

    /** The longest booking, in hours. */
    public const MAX_HOURS = 12;

    /** A weekly booking repeats for at most this many weeks, counting the first. */
    public const MAX_WEEKS = 12;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['room_id' => 'integer', 'user_id' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Bookings that overlap the given time; touching ends don't count.
     *
     * @param  Builder<RoomBooking>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    /**
     * "09:00–10:30".
     */
    public function timeRange(): string
    {
        return $this->starts_at->format('H:i').'–'.$this->ends_at->format('H:i');
    }

    /**
     * Whoever booked it can cancel it until it ends; so can people who edit rooms.
     */
    public function canBeCancelledBy(User $person): bool
    {
        return $this->ends_at->isFuture() && ($this->user_id === $person->id || $person->hasPermission('rooms.edit'));
    }
}
