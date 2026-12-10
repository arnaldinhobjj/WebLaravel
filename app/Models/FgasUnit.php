<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Air conditioning, a heat pump, chiller or cold room that holds
 * fluorinated gas. How much it holds, in tonnes of CO2 equivalent,
 * decides how often it must be leak checked.
 */
#[Fillable(['reference', 'name', 'building_id', 'location', 'refrigerant', 'gwp', 'charge_kg', 'has_leak_detection', 'retired_on'])]
class FgasUnit extends Model
{
    /**
     * Global warming potential of common refrigerants (AR4, as the F-gas
     * regulations use).
     *
     * @var array<string, int>
     */
    public const REFRIGERANTS = [
        'R32' => 675, 'R134a' => 1430, 'R404A' => 3922, 'R407A' => 2107, 'R407C' => 1774, 'R407F' => 1825,
        'R410A' => 2088, 'R448A' => 1387, 'R449A' => 1397, 'R452A' => 2140, 'R454B' => 466, 'R513A' => 631,
        'R1234yf' => 4, 'R1234ze' => 7, 'R290' => 3, 'R600a' => 3, 'R744' => 1,
    ];

    /**
     * Months between leak checks from these tonnes of CO2e upwards, and
     * with automatic leak detection fitted.
     *
     * @var list<array{0: float, 1: int, 2: int}>
     */
    public const INTERVALS = [[500, 3, 6], [50, 6, 12], [5, 12, 24]];

    /** A leak that was found is checked again within this many months of the repair. */
    public const FOLLOW_UP_MONTHS = 1;

    /** Days ahead that a check counts as due soon. */
    public const DUE_SOON_DAYS = 30;

    /** From this GWP, new refrigerant can't top up equipment of 40 tonnes CO2e or more. */
    public const TOP_UP_BAN_GWP = 2500;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'gwp' => 'integer', 'charge_kg' => 'float', 'has_leak_detection' => 'boolean', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<FgasCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(FgasCheck::class)->orderByDesc('checked_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<FgasCheck, $this>
     */
    public function lastCheck(): HasOne
    {
        return $this->hasOne(FgasCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<FgasUnit>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    /**
     * Tonnes of CO2 equivalent: charge in kg times GWP, over 1,000.
     */
    public function tonnesCo2e(): float
    {
        return round($this->charge_kg * $this->gwp / 1000, 2);
    }

    /**
     * Months between leak checks, or null under 5 tonnes, where none are
     * required.
     */
    public function checkEveryMonths(): ?int
    {
        foreach (self::INTERVALS as [$tonnes, $months, $withDetection]) {
            if ($this->tonnesCo2e() >= $tonnes) {
                return $this->has_leak_detection ? $withDetection : $months;
            }
        }

        return null;
    }

    /**
     * Equipment of 500 tonnes or more must have automatic leak detection.
     */
    public function needsLeakDetection(): bool
    {
        return $this->tonnesCo2e() >= 500 && ! $this->has_leak_detection;
    }

    public function isTopUpBanned(): bool
    {
        return $this->gwp >= self::TOP_UP_BAN_GWP && $this->tonnesCo2e() >= 40;
    }

    public function nextDueOn(): ?CarbonInterface
    {
        $last = $this->lastCheck;
        if ($last !== null && $last->leak_found) {
            return $last->checked_on->copy()->addMonthsNoOverflow(self::FOLLOW_UP_MONTHS);
        }
        $months = $this->checkEveryMonths();

        return $months === null ? null : $last?->checked_on->copy()->addMonthsNoOverflow($months);
    }

    /**
     * retired, exempt (under 5 tonnes), leak (the last check found one, so
     * it needs a follow-up check), never (not checked yet), overdue, due
     * (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $due = $this->nextDueOn();

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastCheck?->leak_found === true => 'leak',
            $this->checkEveryMonths() === null => 'exempt',
            $due === null => 'never',
            $due->lt(today()) => 'overdue',
            $due->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
