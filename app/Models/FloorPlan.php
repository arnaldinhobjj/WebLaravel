<?php

namespace App\Models;

use Database\Factories\FloorPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A picture of one floor, with desks and rooms pinned on it to book from.
 */
#[Fillable(['name', 'building_id'])]
class FloorPlan extends Model
{
    /** @use HasFactory<FloorPlanFactory> */
    use HasFactory;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<Desk, $this>
     */
    public function desks(): HasMany
    {
        return $this->hasMany(Desk::class);
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * The picture: the newest file uploaded to the plan.
     */
    public function image(): ?StoredFile
    {
        return StoredFile::where('attachable_type', 'floor_plan')->where('attachable_id', (string) $this->id)->latest('id')->first();
    }
}
