<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A hot desk that people book by the day.
 */
#[Fillable(['code', 'building_id', 'area', 'features', 'out_of_use'])]
class Desk extends Model
{
    /** How far ahead a desk can be booked, in days. */
    public const BOOK_AHEAD_DAYS = 14;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'out_of_use' => 'boolean'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<DeskBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(DeskBooking::class);
    }
}
