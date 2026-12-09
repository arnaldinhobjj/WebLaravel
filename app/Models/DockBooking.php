<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A slot on a loading dock for a delivery or a collection.
 */
#[Fillable(['loading_dock_id', 'kind', 'haulier', 'reference', 'starts_at', 'ends_at', 'arrived_at', 'departed_at', 'user_id'])]
class DockBooking extends Model
{
    public const KINDS = ['delivery' => 'Delivery', 'collection' => 'Collection'];

    /** Slots start and end on the quarter hour. */
    public const STEP_MINUTES = 15;

    /** The longest slot. */
    public const MAX_HOURS = 4;

    /** How far ahead slots can be booked. */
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
        return ['loading_dock_id' => 'integer', 'user_id' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'arrived_at' => 'datetime', 'departed_at' => 'datetime'];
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<DockBooking>  $query
     */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to)->where('ends_at', '>', $from);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    /**
     * "09:00–10:30".
     */
    public function timeRange(): string
    {
        return $this->starts_at->format('H:i').'–'.$this->ends_at->format('H:i');
    }

    /**
     * Booked, on the dock, gone, or a no-show once the slot has ended.
     */
    public function state(): string
    {
        return match (true) {
            $this->departed_at !== null => 'departed',
            $this->arrived_at !== null => 'on_dock',
            $this->ends_at->isPast() => 'no_show',
            default => 'booked',
        };
    }
}
