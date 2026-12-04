<?php

namespace App\Models;

use Database\Factories\MeterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An electricity, gas or water meter and its readings. Usage is the
 * difference between two readings, compared per day.
 */
#[Fillable(['name', 'utility', 'unit', 'building_id', 'serial', 'read_every_days'])]
class Meter extends Model
{
    /** @use HasFactory<MeterFactory> */
    use HasFactory;

    /** @var array<string, array{label: string, unit: string}> */
    public const UTILITIES = [
        'electricity' => ['label' => 'Electricity', 'unit' => 'kWh'],
        'gas' => ['label' => 'Gas', 'unit' => 'm³'],
        'water' => ['label' => 'Water', 'unit' => 'm³'],
    ];

    /** A period's daily use above this many times the usual is flagged. */
    public const UNUSUAL_FACTOR = 1.5;

    /** Earlier periods needed before one can be called unusual. */
    public const UNUSUAL_AFTER_PERIODS = 2;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'read_every_days' => 'integer'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<MeterReading, $this>
     */
    public function readings(): HasMany
    {
        return $this->hasMany(MeterReading::class)->orderBy('read_on');
    }

    /**
     * @return HasOne<MeterReading, $this>
     */
    public function latestReading(): HasOne
    {
        return $this->hasOne(MeterReading::class)->ofMany(['read_on' => 'max', 'id' => 'max']);
    }

    /**
     * A reading or amount without trailing zeros, e.g. "1,204.5".
     */
    public static function formatNumber(float $value): string
    {
        return str_contains($formatted = number_format($value, 2, '.', ','), '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    public function utilityLabel(): string
    {
        return self::UTILITIES[$this->utility]['label'] ?? $this->utility;
    }

    /**
     * When the next reading is due: read_every_days after the last one (today if never read).
     */
    public function nextReadingDue(): Carbon
    {
        $last = $this->latestReading?->read_on;

        return $last === null ? today() : $last->copy()->addDays($this->read_every_days);
    }

    public function isReadingOverdue(): bool
    {
        return $this->nextReadingDue()->lt(today());
    }

    /**
     * The use between each pair of readings, oldest first, with whether the
     * daily use is unusually high against the periods before it.
     *
     * @return list<array{from: Carbon, to: Carbon, days: int, used: float, per_day: float, unusual: bool}>
     */
    public function periods(): array
    {
        $readings = $this->relationLoaded('readings') ? $this->readings : $this->readings()->get();
        $periods = [];

        foreach ($readings->values() as $index => $reading) {
            if ($index === 0) {
                continue;
            }

            $previous = $readings[$index - 1];
            $days = max(1, (int) $previous->read_on->diffInDays($reading->read_on));
            $used = round($reading->value - $previous->value, 2);
            $perDay = round($used / $days, 2);

            $earlier = array_column($periods, 'per_day');
            $usual = count($earlier) >= self::UNUSUAL_AFTER_PERIODS ? array_sum($earlier) / count($earlier) : null;

            $periods[] = [
                'from' => $previous->read_on,
                'to' => $reading->read_on,
                'days' => $days,
                'used' => $used,
                'per_day' => $perDay,
                'unusual' => $usual !== null && $usual > 0 && $perDay > $usual * self::UNUSUAL_FACTOR,
            ];
        }

        return $periods;
    }
}
