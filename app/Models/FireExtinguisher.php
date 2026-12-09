<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A fire extinguisher on the register. Each one is serviced by the
 * contractor once a year; one never serviced is due straight away.
 */
#[Fillable(['code', 'type', 'location', 'building_id', 'last_serviced_on'])]
class FireExtinguisher extends Model
{
    /**
     * @var array<string, string>
     */
    public const TYPES = [
        'water' => 'Water',
        'foam' => 'Foam',
        'co2' => 'CO2',
        'powder' => 'Dry powder',
        'wet_chemical' => 'Wet chemical',
    ];

    public const SERVICE_EVERY_MONTHS = 12;

    public const DUE_SOON_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'last_serviced_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * Never serviced, or serviced long enough ago that it is due by the given day.
     *
     * @param  Builder<FireExtinguisher>  $query
     */
    public function scopeServiceDueBy(Builder $query, Carbon|CarbonImmutable $day): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('last_serviced_on')
            ->orWhere('last_serviced_on', '<=', $day->copy()->subMonths(self::SERVICE_EVERY_MONTHS)->toDateString()));
    }

    public function serviceDueOn(): ?Carbon
    {
        return $this->last_serviced_on?->copy()->addMonths(self::SERVICE_EVERY_MONTHS);
    }

    /**
     * 'overdue', 'soon' or 'ok'.
     */
    public function serviceState(): string
    {
        $due = $this->serviceDueOn();

        return match (true) {
            $due === null || $due->lt(today()) => 'overdue',
            $due->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'soon',
            default => 'ok',
        };
    }

    public function typeName(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
