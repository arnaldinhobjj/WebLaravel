<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A row of numbered lockers in one place, e.g. "Changing room B" with
 * lockers B-1 to B-40.
 */
#[Fillable(['name', 'location', 'prefix'])]
class LockerBank extends Model
{
    public const MAX_LOCKERS = 200;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return HasMany<Locker, $this>
     */
    public function lockers(): HasMany
    {
        return $this->hasMany(Locker::class)->orderBy('number');
    }
}
