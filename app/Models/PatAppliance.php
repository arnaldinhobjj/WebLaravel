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
 * A portable electrical appliance on the PAT register.
 */
#[Fillable(['asset_code', 'description', 'building_id', 'location', 'retest_months', 'retired_at'])]
class PatAppliance extends Model
{
    public const RETEST_MONTHS = [3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Every year', 24 => 'Every 2 years', 48 => 'Every 4 years'];

    /** Days ahead that a retest counts as due soon. */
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
        return ['building_id' => 'integer', 'retest_months' => 'integer', 'retired_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<PatTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(PatTest::class)->orderByDesc('tested_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<PatTest, $this>
     */
    public function lastTest(): HasOne
    {
        return $this->hasOne(PatTest::class)->ofMany(['tested_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<PatAppliance>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_at');
    }

    /**
     * When the next test is due: straight away if it has never been tested.
     */
    public function nextDueOn(): CarbonInterface
    {
        return $this->lastTest?->tested_on->copy()->addMonthsNoOverflow($this->retest_months) ?? today();
    }

    /**
     * failed, overdue, due (within DUE_SOON_DAYS), ok or retired.
     */
    public function status(): string
    {
        return match (true) {
            $this->retired_at !== null => 'retired',
            $this->lastTest !== null && ! $this->lastTest->passed => 'failed',
            $this->lastTest === null || $this->nextDueOn()->lt(today()) => 'overdue',
            $this->nextDueOn()->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
