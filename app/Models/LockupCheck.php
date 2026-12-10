<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A building locked up for the night: who did it, when, whether the alarm
 * was set and each point checked.
 */
#[Fillable(['building_id', 'checked_by_id', 'checked_at', 'alarm_set', 'problems', 'notes'])]
class LockupCheck extends Model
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
        return ['building_id' => 'integer', 'checked_by_id' => 'integer', 'checked_at' => 'datetime', 'alarm_set' => 'boolean', 'problems' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_id');
    }

    /**
     * @return HasMany<LockupCheckItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(LockupCheckItem::class)->orderBy('id');
    }
}
