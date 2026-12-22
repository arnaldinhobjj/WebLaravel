<?php

namespace App\Models;

use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A meeting or training room people can book.
 */
#[Fillable(['name', 'building_id', 'capacity', 'features', 'display_hides_titles'])]
#[Hidden(['display_token'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'capacity' => 'integer', 'display_hides_titles' => 'boolean'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<RoomBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(RoomBooking::class)->orderBy('starts_at');
    }

    /**
     * "Board room · Building C · 12 people".
     */
    public function summary(): string
    {
        return collect([$this->building?->label(), $this->capacity ? "{$this->capacity} people" : null, $this->features])->filter()->implode(' · ');
    }
}
