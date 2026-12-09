<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A loading dock that hauliers book slots on.
 */
#[Fillable(['name', 'building_id', 'out_of_use'])]
class LoadingDock extends Model
{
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
     * @return HasMany<DockBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(DockBooking::class)->orderBy('starts_at');
    }
}
