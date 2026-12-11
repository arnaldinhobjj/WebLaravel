<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trailer in the yard, from the gate in to the gate out.
 */
#[Fillable(['trailer_number', 'haulier', 'building_id', 'bay', 'purpose', 'load', 'seal_number', 'loading_dock_id', 'arrived_at', 'departed_at', 'departure_seal', 'notes', 'checked_in_by_id', 'checked_out_by_id'])]
class YardTrailer extends Model
{
    public const PURPOSES = [
        'inbound' => 'To unload',
        'outbound' => 'To load',
        'storage' => 'Parked',
    ];

    public const LOADS = ['loaded' => 'Loaded', 'part' => 'Part loaded', 'empty' => 'Empty'];

    /** Hours a trailer can stand before it's flagged: hauliers charge for waiting. */
    public const DWELL_HOURS = 48;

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
            'building_id' => 'integer', 'loading_dock_id' => 'integer', 'checked_in_by_id' => 'integer', 'checked_out_by_id' => 'integer',
            'arrived_at' => 'datetime', 'departed_at' => 'datetime',
        ];
    }

    /**
     * Keeps on_yard_number in step with departed_at, for its unique index.
     */
    protected static function booted(): void
    {
        static::saving(function (self $trailer): void {
            $trailer->on_yard_number = $trailer->departed_at === null ? self::normalise($trailer->trailer_number) : null;
            if ($trailer->departed_at !== null) {
                $trailer->loading_dock_id = null;
            }
        });
    }

    /**
     * Trailer numbers match whatever their spacing and case.
     */
    public static function normalise(string $number): string
    {
        return mb_strtoupper(preg_replace('/[\s-]+/', '', $number));
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<LoadingDock, $this>
     */
    public function dock(): BelongsTo
    {
        return $this->belongsTo(LoadingDock::class, 'loading_dock_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by_id');
    }

    /**
     * @param  Builder<YardTrailer>  $query
     */
    public function scopeOnYard(Builder $query): void
    {
        $query->whereNull('departed_at');
    }

    public function isOnYard(): bool
    {
        return $this->departed_at === null;
    }

    /**
     * How long it has stood, or stood, in the yard, e.g. "2 days 3 h".
     */
    public function dwell(?CarbonInterface $until = null): string
    {
        $minutes = (int) $this->arrived_at->diffInMinutes($until ?? $this->departed_at ?? now());
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);

        return match (true) {
            $days > 0 => $days.' '.str('day')->plural($days).($hours > 0 ? " {$hours} h" : ''),
            $hours > 0 => "{$hours} h ".($minutes % 60).' min',
            default => ($minutes % 60).' min',
        };
    }

    /**
     * On the yard longer than DWELL_HOURS.
     */
    public function isOverstaying(): bool
    {
        return $this->isOnYard() && $this->arrived_at->lt(now()->subHours(self::DWELL_HOURS));
    }
}
