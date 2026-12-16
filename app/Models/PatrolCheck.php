<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A checkpoint checked on a patrol, with what was found. The checkpoint's name
 * is kept so the history still reads right if the route changes.
 */
#[Fillable(['patrol_checkpoint_id', 'checkpoint_name', 'checked_at', 'note', 'problem', 'latitude', 'longitude', 'accuracy_metres'])]
class PatrolCheck extends Model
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
        return ['patrol_id' => 'integer', 'patrol_checkpoint_id' => 'integer', 'checked_at' => 'datetime', 'problem' => 'boolean', 'latitude' => 'float', 'longitude' => 'float', 'accuracy_metres' => 'integer'];
    }

    /**
     * Where the phone was when it was checked, on a map, if it shared that.
     */
    public function mapUrl(): ?string
    {
        return Geo::mapUrl($this->latitude, $this->longitude);
    }

    /**
     * @return BelongsTo<Patrol, $this>
     */
    public function patrol(): BelongsTo
    {
        return $this->belongsTo(Patrol::class);
    }
}
