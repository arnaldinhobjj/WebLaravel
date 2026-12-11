<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One person's shift on the rota. A shift that ends at or before its start
 * time runs past midnight into the next day.
 */
#[Fillable(['user_id', 'starts_at', 'ends_at', 'position', 'note', 'created_by_id'])]
class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory;

    /** The longest shift the rota accepts, in hours. */
    public const MAX_HOURS = 16;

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
            'user_id' => 'integer',
            'created_by_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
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
     * Start and end from a day and two "HH:MM" times; an end at or before the
     * start is on the next day (a night shift).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function timesFor(string $date, string $start, string $end): array
    {
        $startsAt = Carbon::parse("{$date} {$start}");
        $endsAt = Carbon::parse("{$date} {$end}");
        if ($endsAt->lte($startsAt)) {
            $endsAt->addDay();
        }

        return [$startsAt, $endsAt];
    }

    public function isNow(): bool
    {
        return now()->betweenIncluded($this->starts_at, $this->ends_at) && ! now()->eq($this->ends_at);
    }

    public function hours(): float
    {
        return round($this->starts_at->diffInMinutes($this->ends_at) / 60, 2);
    }

    /**
     * "06:00–14:00", or "22:00–06:00 (+1)" for a night shift.
     */
    public function timeRange(): string
    {
        return $this->starts_at->format('H:i').'–'.$this->ends_at->format('H:i').($this->ends_at->isSameDay($this->starts_at) ? '' : ' (+1)');
    }

    /**
     * Offers to swap this shift.
     *
     * @return HasMany<ShiftSwap, $this>
     */
    public function swaps(): HasMany
    {
        return $this->hasMany(ShiftSwap::class);
    }

    /**
     * Shifts that overlap the period from $from to $to.
     *
     * @param  Builder<Shift>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    /**
     * @param  Builder<Shift>  $query
     */
    public function scopeHappeningNow(Builder $query): void
    {
        $query->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }
}
