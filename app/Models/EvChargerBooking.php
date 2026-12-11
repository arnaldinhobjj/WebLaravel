<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone's slot on an EV charger.
 */
#[Fillable(['ev_charger_id', 'user_id', 'starts_at', 'ends_at', 'registration'])]
class EvChargerBooking extends Model
{
    /** The longest slot, so everyone gets a turn. */
    public const MAX_HOURS = 4;

    /** Slots a person can have starting on the same day. */
    public const PER_DAY = 1;

    /** How far ahead a charger can be booked. */
    public const BOOK_AHEAD_DAYS = 7;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ev_charger_id' => 'integer', 'user_id' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<EvCharger, $this>
     */
    public function charger(): BelongsTo
    {
        return $this->belongsTo(EvCharger::class, 'ev_charger_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<EvChargerBooking>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    public function when(?CarbonInterface $day = null): string
    {
        if ($day !== null && $this->starts_at->isSameDay($day)) {
            return $this->starts_at->format('H:i').'–'.$this->ends_at->format('H:i');
        }

        return $this->starts_at->format('D j M H:i').'–'.$this->ends_at->format('H:i');
    }
}
