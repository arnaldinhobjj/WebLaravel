<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A flush of a water outlet, or a temperature reading taken from it.
 */
#[Fillable(['water_outlet_id', 'kind', 'temperature', 'checked_at', 'user_id', 'note'])]
class WaterCheck extends Model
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
        return ['water_outlet_id' => 'integer', 'user_id' => 'integer', 'temperature' => 'decimal:1', 'checked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<WaterOutlet, $this>
     */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(WaterOutlet::class, 'water_outlet_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
