<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone working alone. They check in at least every so often and say when
 * they are finished; a missed check-in or a finish time that has passed makes
 * the session overdue, so someone can go and look for them.
 */
#[Fillable(['user_id', 'location', 'activity', 'phone', 'check_every_minutes', 'started_at', 'expected_end_at', 'last_check_in_at', 'check_in_latitude', 'check_in_longitude', 'check_in_accuracy_metres', 'ended_at', 'ended_by_id', 'end_note'])]
class LoneWorkSession extends Model
{
    /**
     * @var list<int>
     */
    public const CHECK_INTERVALS = [30, 60, 120];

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
            'user_id' => 'integer', 'ended_by_id' => 'integer', 'check_every_minutes' => 'integer',
            'check_in_latitude' => 'float', 'check_in_longitude' => 'float', 'check_in_accuracy_metres' => 'integer',
            'started_at' => 'datetime', 'expected_end_at' => 'datetime', 'last_check_in_at' => 'datetime', 'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function endedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    /**
     * When the next check-in is due: the regular interval, or the finish time
     * if that comes first.
     */
    public function nextCheckInDue(): Carbon
    {
        $regular = $this->last_check_in_at->copy()->addMinutes($this->check_every_minutes);

        return $regular->lt($this->expected_end_at) ? $regular : $this->expected_end_at->copy();
    }

    /**
     * The last check-in's position on a map, when the phone shared it.
     */
    public function checkInMapUrl(): ?string
    {
        return Geo::mapUrl($this->check_in_latitude, $this->check_in_longitude);
    }

    public function isOverdue(): bool
    {
        return $this->ended_at === null && $this->nextCheckInDue()->lt(now());
    }
}
