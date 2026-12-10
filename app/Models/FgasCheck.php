<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A leak check by a certified engineer, with any refrigerant added.
 */
#[Fillable(['fgas_unit_id', 'checked_on', 'engineer', 'leak_found', 'repaired', 'refilled_kg', 'notes', 'user_id'])]
class FgasCheck extends Model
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
        return ['fgas_unit_id' => 'integer', 'checked_on' => 'date', 'leak_found' => 'boolean', 'repaired' => 'boolean', 'refilled_kg' => 'float', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<FgasUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(FgasUnit::class, 'fgas_unit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
