<?php

namespace App\Services;

use App\Models\FgasCheck;
use App\Models\FuelFillUp;
use App\Models\Meter;
use App\Models\MileageJourney;
use App\Models\WasteCollection;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Greenhouse gas emissions over a period, worked out from what the
 * registers already hold: meter readings, fuel fill-ups, refrigerant
 * top-ups, waste collections and business mileage, times the conversion
 * factors in config/fortvale.php.
 *
 * Scope 1 is what is burnt or leaked on site and in our own vehicles,
 * scope 2 the electricity bought, scope 3 water, waste and journeys in
 * people's own vehicles.
 */
class CarbonFootprint
{
    public const SCOPES = [1 => 'Scope 1: direct', 2 => 'Scope 2: electricity', 3 => 'Scope 3: water, waste and business travel'];

    /**
     * Fleet vehicles are counted as running on this fuel by kind; cars on
     * petrol, the rest on diesel.
     */
    public const FUEL_BY_KIND = ['car' => 'petrol'];

    /** @var array<string, float> */
    private array $factors;

    /** @var array<string, array{scope: int, source: string, amount: float, unit: string, factor: float, kg: float}> */
    private array $rows = [];

    /** @var array<string, array<int, float>> */
    private array $months = [];

    /** @var list<string> */
    private array $notCounted = [];

    public function __construct(private CarbonImmutable $from, private CarbonImmutable $to)
    {
        $this->from = $from->startOfDay();
        $this->to = $to->startOfDay();
        $this->factors = array_map('floatval', config('fortvale.carbon.factors', []));
        for ($month = $this->from->startOfMonth(); $month->lte($this->to); $month = $month->addMonth()) {
            $this->months[$month->format('Y-m')] = [1 => 0.0, 2 => 0.0, 3 => 0.0];
        }
    }

    /**
     * @return array{rows: list<array{scope: int, source: string, amount: float, unit: string, factor: float, kg: float}>, scopes: array<int, float>, total: float, months: array<string, array<int, float>>, notCounted: list<string>}
     */
    public function calculate(): array
    {
        $this->meters();
        $this->fuel();
        $this->refrigerant();
        $this->waste();
        $this->mileage();

        $rows = collect($this->rows)->sortBy([['scope', 'asc'], ['kg', 'desc']])->values()->all();
        $scopes = [1 => 0.0, 2 => 0.0, 3 => 0.0];
        foreach ($rows as $row) {
            $scopes[$row['scope']] += $row['kg'] / 1000;
        }

        return [
            'rows' => $rows,
            'scopes' => $scopes,
            'total' => array_sum($scopes),
            'months' => array_map(fn (array $scopes): array => array_map(fn (float $kg): float => $kg / 1000, $scopes), $this->months),
            'notCounted' => $this->notCounted,
        ];
    }

    /**
     * Use between readings is spread evenly over the days between them,
     * so only the part inside the period counts.
     */
    private function meters(): void
    {
        $meters = Meter::with('readings')->whereIn('utility', ['electricity', 'gas', 'water'])->orderBy('name')->get();
        foreach ($meters as $meter) {
            [$key, $multiplier, $unit] = $this->meterFactor($meter) ?? [null, 0, ''];
            if ($key === null) {
                $this->notCounted[] = "{$meter->name}: readings in “{$meter->unit}” can’t be converted.";

                continue;
            }
            [$scope, $source] = match ($meter->utility) {
                'electricity' => [2, 'Electricity'],
                'gas' => [1, 'Gas'],
                default => [3, 'Water'],
            };
            foreach ($meter->periods() as $period) {
                if ($period['used'] <= 0) {
                    continue;
                }
                $this->spread(CarbonImmutable::instance($period['from'])->startOfDay(), CarbonImmutable::instance($period['to'])->startOfDay(), $period['used'] * $multiplier, $scope, $source, $unit, $key);
            }
        }
    }

    /**
     * Which factor a meter's readings take, and what to multiply them by
     * to get its unit, from the unit written on the meter.
     *
     * @return array{0: string, 1: float, 2: string}|null
     */
    private function meterFactor(Meter $meter): ?array
    {
        $unit = str_replace(['³', ' '], ['3', ''], mb_strtolower((string) $meter->unit));

        return match (true) {
            $meter->utility === 'electricity' && $unit === 'kwh' => ['electricity_kwh', 1.0, 'kWh'],
            $meter->utility === 'electricity' && $unit === 'mwh' => ['electricity_kwh', 1000.0, 'kWh'],
            $meter->utility === 'gas' && $unit === 'kwh' => ['gas_kwh', 1.0, 'kWh'],
            $meter->utility === 'gas' && $unit === 'm3' => ['gas_m3', 1.0, 'm³'],
            $meter->utility === 'water' && $unit === 'm3' => ['water_m3', 1.0, 'm³'],
            $meter->utility === 'water' && in_array($unit, ['l', 'litres', 'liters'], true) => ['water_m3', 0.001, 'm³'],
            default => null,
        };
    }

    private function fuel(): void
    {
        $fillUps = FuelFillUp::with('vehicle')->whereDate('filled_on', '>=', $this->from)->whereDate('filled_on', '<=', $this->to)->get();
        foreach ($fillUps as $fillUp) {
            $fuel = self::FUEL_BY_KIND[$fillUp->vehicle?->kind ?? ''] ?? 'diesel';
            $this->add($fillUp->filled_on, (float) $fillUp->litres, 1, 'Fleet '.$fuel, 'litres', $fuel.'_litre');
        }
    }

    private function refrigerant(): void
    {
        $checks = FgasCheck::with('unit')->whereNotNull('refilled_kg')->whereDate('checked_on', '>=', $this->from)->whereDate('checked_on', '<=', $this->to)->get();
        foreach ($checks as $check) {
            $source = 'Refrigerant topped up ('.$check->refrigerantAtTheTime().')';
            $this->add($check->checked_on, (float) $check->refilled_kg, 1, $source, 'kg', null, (float) $check->gwpAtTheTime());
        }
    }

    private function waste(): void
    {
        $collections = WasteCollection::whereDate('collected_on', '>=', $this->from)->whereDate('collected_on', '<=', $this->to)->get();
        foreach ($collections as $collection) {
            $recycled = ! in_array($collection->stream, WasteCollection::NOT_RECYCLED, true);
            $this->add($collection->collected_on, $collection->weight_kg / 1000, 3, $recycled ? 'Waste recycled' : 'Waste not recycled', 'tonnes', $recycled ? 'waste_recycled_tonne' : 'waste_landfill_tonne');
        }
    }

    private function mileage(): void
    {
        $journeys = MileageJourney::counted()->whereIn('vehicle', ['car', 'motorcycle'])
            ->whereDate('travelled_on', '>=', $this->from)->whereDate('travelled_on', '<=', $this->to)->get();
        foreach ($journeys as $journey) {
            $this->add($journey->travelled_on, $journey->miles, 3, $journey->vehicle === 'car' ? 'Business mileage by car' : 'Business mileage by motorcycle', 'miles', $journey->vehicle.'_mile');
        }
    }

    /**
     * Spreads an amount evenly over the days from one date to another and
     * adds the share that falls in the period, month by month.
     */
    private function spread(CarbonImmutable $start, CarbonImmutable $end, float $amount, int $scope, string $source, string $unit, string $key): void
    {
        $days = max(1, (int) $start->diffInDays($end));
        $perDay = $amount / $days;
        $first = $start->max($this->from);
        $last = $end->subDay()->min($this->to);
        for ($month = $first->startOfMonth(); $month->lte($last); $month = $month->addMonth()) {
            $inside = (int) $first->max($month)->diffInDays($last->min($month->endOfMonth())->startOfDay()) + 1;
            if ($inside > 0) {
                $this->add($month->max($first), $perDay * $inside, $scope, $source, $unit, $key);
            }
        }
    }

    /**
     * Adds an amount of activity on a date, converted with a factor from
     * config (or a given one, for refrigerant's GWP). Activity only adds up
     * within one source, unit and factor, so gas metered in kWh and in m³
     * (or one refrigerant at two GWPs) stay on separate rows.
     */
    private function add(CarbonInterface $on, float $amount, int $scope, string $source, string $unit, ?string $key, ?float $factor = null): void
    {
        $factor ??= $this->factors[$key] ?? 0.0;
        $kg = $amount * $factor;
        $rowKey = "{$source}|{$unit}|{$factor}";
        $row = $this->rows[$rowKey] ?? ['scope' => $scope, 'source' => $source, 'amount' => 0.0, 'unit' => $unit, 'factor' => $factor, 'kg' => 0.0];
        $row['amount'] += $amount;
        $row['kg'] += $kg;
        $this->rows[$rowKey] = $row;

        $month = $on->format('Y-m');
        if (isset($this->months[$month])) {
            $this->months[$month][$scope] += $kg;
        }
    }
}
