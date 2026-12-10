<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An electric vehicle charger in the car park.
 */
#[Fillable(['name', 'location', 'power_kw', 'out_of_use'])]
class EvCharger extends Model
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
        return ['power_kw' => 'float', 'out_of_use' => 'boolean'];
    }

    /**
     * @return HasMany<EvChargerBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(EvChargerBooking::class)->orderBy('starts_at');
    }
}
