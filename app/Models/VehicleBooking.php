<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone has a pool vehicle from one time to another.
 */
#[Fillable(['vehicle_id', 'user_id', 'starts_at', 'ends_at', 'purpose'])]
class VehicleBooking extends Model
{
    /** The longest a pool vehicle can be booked for at once. */
    public const MAX_HOURS = 72;

    /** How far ahead pool vehicles can be booked. */
    public const BOOK_AHEAD_DAYS = 28;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['vehicle_id' => 'integer', 'user_id' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<VehicleBooking>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    /**
     * "Wed 9 Dec 08:00 – 17:30", or "08:00–17:30" when it's on the given day.
     */
    public function when(?CarbonInterface $day = null): string
    {
        if ($day !== null && $this->starts_at->isSameDay($day) && $this->ends_at->isSameDay($day)) {
            return $this->starts_at->format('H:i').'–'.$this->ends_at->format('H:i');
        }
        $end = $this->ends_at->isSameDay($this->starts_at) ? $this->ends_at->format('H:i') : $this->ends_at->format('D j M H:i');

        return $this->starts_at->format('D j M H:i').' – '.$end;
    }
}
