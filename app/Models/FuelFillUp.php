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
     * ends it. Part fills count towards the next full one; a fill-up with no
     * odometer reading breaks the chain.
     *
     * @param  Collection<int, FuelFillUp>  $fillUps
     * @return array<int, float>
     */
    public static function milesPerGallon(Collection $fillUps): array
    {
        return array_map(fn (array $stretch): float => round($stretch['miles'] / ($stretch['litres'] / self::LITRES_PER_GALLON), 1), self::stretches($fillUps));
    }

    /**
     * Miles per gallon over all the stretches together: total miles over total
     * fuel, so a long stretch counts for more than a short one.
     *
     * @param  Collection<int, FuelFillUp>  $fillUps
     */
    public static function overallMilesPerGallon(Collection $fillUps): ?float
    {
        $stretches = self::stretches($fillUps);
        $litres = array_sum(array_column($stretches, 'litres'));

        return $litres > 0 ? round(array_sum(array_column($stretches, 'miles')) / ($litres / self::LITRES_PER_GALLON), 1) : null;
    }

    /**
     * @param  Collection<int, FuelFillUp>  $fillUps
     * @return array<int, array{miles: int, litres: float}>
     */
    private static function stretches(Collection $fillUps): array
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
                $result[$fillUp->id] = ['miles' => $fillUp->odometer - $lastFull->odometer, 'litres' => $litresSince];
            }
            $lastFull = $fillUp;
            $litresSince = 0.0;
        }

        return $result;
    }
}
