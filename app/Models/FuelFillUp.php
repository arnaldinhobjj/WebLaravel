<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fuel put in a vehicle at the pump.
 */
#[Fillable(['vehicle_id', 'user_id', 'filled_on', 'litres', 'cost_cents', 'odometer', 'full_tank'])]
class FuelFillUp extends Model
{
    /** Litres in an imperial gallon. */
    public const LITRES_PER_GALLON = 4.54609;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['vehicle_id' => 'integer', 'user_id' => 'integer', 'filled_on' => 'date', 'litres' => 'decimal:2', 'cost_cents' => 'integer', 'odometer' => 'integer', 'full_tank' => 'boolean'];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pencePerLitre(): float
    {
        return $this->cost_cents / (float) $this->litres;
    }

    /**
     * Miles per gallon for each brim-to-brim stretch, keyed by the fill-up that
     * closes it: the miles since the last full tank, over all the fuel put in
     * since then. Fill-ups without an odometer reading break the chain.
     *
     * @param  Collection<int, FuelFillUp>  $fillUps
     * @return array<int, float>
     */
    public static function milesPerGallon(Collection $fillUps): array
    {
        $result = [];
        $lastFull = null;
        $litresSince = 0.0;
        foreach ($fillUps->sortBy([['filled_on', 'asc'], ['id', 'asc']]) as $fillUp) {
            if ($fillUp->odometer === null) {
                $lastFull = null;

                continue;
            }
            $litresSince += (float) $fillUp->litres;
            if (! $fillUp->full_tank) {
                continue;
            }
            if ($lastFull !== null && $fillUp->odometer > $lastFull->odometer && $litresSince > 0) {
                $result[$fillUp->id] = round(($fillUp->odometer - $lastFull->odometer) / ($litresSince / self::LITRES_PER_GALLON), 1);
            }
            $lastFull = $fillUp;
            $litresSince = 0.0;
        }

        return $result;
    }
}
