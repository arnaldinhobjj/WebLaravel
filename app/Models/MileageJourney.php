<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A business journey in someone's own vehicle, paid through an expense
 * claim at the HMRC approved mileage rates: for a car or van, 45p a mile
 * for the first 10,000 business miles in the tax year and 25p after, plus
 * 5p a mile for each passenger who is also travelling for work; 24p for a
 * motorcycle and 20p for a bicycle.
 */
#[Fillable(['user_id', 'expense_claim_id', 'travelled_on', 'from_place', 'to_place', 'is_return', 'purpose', 'vehicle', 'miles', 'passengers', 'full_rate_miles', 'reduced_rate_miles'])]
class MileageJourney extends Model
{
    /** @var array<string, string> */
    public const VEHICLES = ['car' => 'Car or van', 'motorcycle' => 'Motorcycle', 'bicycle' => 'Bicycle'];

    /**
     * Pence a mile: the car rate up to FULL_RATE_MILES, then the reduced
     * rate; motorcycles and bicycles have one rate.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const RATES = ['car' => [45, 25], 'motorcycle' => [24, 24], 'bicycle' => [20, 20]];

    public const FULL_RATE_MILES = 10000;

    public const PASSENGER_PENCE = 5;

    public const MAX_PASSENGERS = 8;

    public const MAX_MILES = 2000;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'expense_claim_id' => 'integer', 'travelled_on' => 'date', 'is_return' => 'boolean',
            'miles' => 'float', 'passengers' => 'integer', 'full_rate_miles' => 'float', 'reduced_rate_miles' => 'float',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ExpenseClaim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(ExpenseClaim::class, 'expense_claim_id');
    }

    /**
     * Journeys whose claim still counts: waiting or approved.
     *
     * @param  Builder<MileageJourney>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereHas('claim', fn ($claims) => $claims->whereIn('status', ['pending', 'approved']));
    }

    /**
     * The UK tax year a date falls in starts on 6 April.
     */
    public static function taxYearStart(CarbonInterface $date): CarbonImmutable
    {
        $start = CarbonImmutable::create($date->year, 4, 6);

        return $date->lt($start) ? $start->subYear() : $start;
    }

    /**
     * "2026–27".
     */
    public static function taxYearLabel(CarbonInterface $start): string
    {
        return $start->year.'–'.substr((string) ($start->year + 1), -2);
    }

    /**
     * Car miles someone has already claimed (waiting or approved) in the
     * tax year of the given date.
     */
    public static function carMilesInTaxYear(int $userId, CarbonInterface $date): float
    {
        $start = self::taxYearStart($date);

        return (float) self::where('user_id', $userId)->where('vehicle', 'car')->counted()
            ->where('travelled_on', '>=', $start->toDateString())->where('travelled_on', '<', $start->addYear()->toDateString())
            ->sum('miles');
    }

    /**
     * How a journey splits between the full and reduced rates, and what it
     * pays in pence.
     *
     * @return array{full: float, reduced: float, pence: int}
     */
    public static function price(string $vehicle, float $miles, int $passengers, float $carMilesBefore): array
    {
        [$fullRate, $reducedRate] = self::RATES[$vehicle];
        $full = $vehicle === 'car' ? round(min($miles, max(0, self::FULL_RATE_MILES - $carMilesBefore)), 1) : $miles;
        $reduced = round($miles - $full, 1);
        $passengerPence = $vehicle === 'car' ? $miles * $passengers * self::PASSENGER_PENCE : 0;

        return ['full' => $full, 'reduced' => $reduced, 'pence' => (int) round($full * $fullRate + $reduced * $reducedRate + $passengerPence)];
    }

    public function route(): string
    {
        return "{$this->from_place} to {$this->to_place}".($this->is_return ? ' and back' : '');
    }

    /**
     * "120 mi at 45p, 30 mi at 25p, 1 passenger".
     */
    public function breakdown(): string
    {
        [$fullRate, $reducedRate] = self::RATES[$this->vehicle] ?? [0, 0];

        return collect([
            $this->full_rate_miles > 0 ? self::miles($this->full_rate_miles)." at {$fullRate}p" : null,
            $this->reduced_rate_miles > 0 ? self::miles($this->reduced_rate_miles)." at {$reducedRate}p" : null,
            $this->passengers > 0 ? $this->passengers.' '.str('passenger')->plural($this->passengers).' at '.self::PASSENGER_PENCE.'p' : null,
        ])->filter()->implode(', ');
    }

    /**
     * "12.5 mi", or "12 mi" for whole miles.
     */
    public static function miles(float $miles): string
    {
        return rtrim(rtrim(number_format($miles, 1), '0'), '.').' mi';
    }
}
