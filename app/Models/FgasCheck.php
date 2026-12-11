<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A leak check by a certified engineer, with any refrigerant added.
 */
#[Fillable(['fgas_unit_id', 'checked_on', 'engineer', 'leak_found', 'repaired', 'refilled_kg', 'refrigerant', 'gwp', 'notes', 'user_id'])]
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
        return ['fgas_unit_id' => 'integer', 'checked_on' => 'date', 'leak_found' => 'boolean', 'repaired' => 'boolean', 'refilled_kg' => 'float', 'gwp' => 'integer', 'user_id' => 'integer'];
    }

    /**
     * The refrigerant the unit held when the check was recorded, or its
     * current one for checks recorded before that was kept.
     */
    public function refrigerantAtTheTime(): string
    {
        return $this->refrigerant ?? $this->unit->refrigerant;
    }

    /**
     * The GWP of the refrigerant the unit held when the check was recorded,
     * so a top-up keeps its emissions if the unit is converted later.
     */
    public function gwpAtTheTime(): int
    {
        return $this->gwp ?? $this->unit->gwp;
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
