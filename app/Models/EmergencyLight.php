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
 * An emergency light, or a circuit of them, that is tested monthly and
 * given a full-duration test every year.
 */
#[Fillable(['reference', 'building_id', 'location', 'kind', 'retired_on'])]
class EmergencyLight extends Model
{
    /** @var array<string, string> */
    public const KINDS = [
        'non_maintained' => 'Non-maintained (on only in a power cut)',
        'maintained' => 'Maintained (always on)',
        'exit_sign' => 'Exit sign',
    ];

    /** Days ahead that a test counts as due soon. */
    public const DUE_SOON_DAYS = 7;

    /** Days ahead that the annual test counts as due soon. */
    public const ANNUAL_DUE_SOON_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<EmergencyLightTest, $this>
     */
    public function tests(): HasMany
    {
        return $this->hasMany(EmergencyLightTest::class)->orderByDesc('tested_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<EmergencyLightTest, $this>
     */
    public function lastTest(): HasOne
    {
        return $this->hasOne(EmergencyLightTest::class)->ofMany(['tested_on' => 'max', 'id' => 'max']);
    }

    /**
     * @return HasOne<EmergencyLightTest, $this>
     */
    public function lastAnnualTest(): HasOne
    {
        return $this->hasOne(EmergencyLightTest::class)->ofMany(['tested_on' => 'max', 'id' => 'max'], fn (Builder $query) => $query->where('kind', 'annual'));
    }

    /**
     * @param  Builder<EmergencyLight>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    /**
     * The next monthly test: a month after the last test of either kind,
     * since a full-duration test also shows the light works.
     */
    public function monthlyDueOn(): ?CarbonInterface
    {
        return $this->lastTest?->tested_on->copy()->addMonthNoOverflow();
    }

    /**
     * The next full-duration test: a year after the last one, or a year
     * after the light was added if it has never had one.
     */
    public function annualDueOn(): CarbonInterface
    {
        return ($this->lastAnnualTest?->tested_on ?? $this->created_at ?? today())->copy()->startOfDay()->addYearNoOverflow();
    }

    /**
     * The failure still standing: the last test, if it failed, or else the
     * last annual test, if it failed. A flick test passing afterwards
     * doesn't show the battery now lasts the full duration, so an annual
     * failure stands until an annual test passes.
     */
    public function standingFailure(): ?EmergencyLightTest
    {
        return collect([$this->lastTest, $this->lastAnnualTest])->first(fn (?EmergencyLightTest $test): bool => $test?->result === 'fail');
    }

    /**
     * retired, failed (its last test failed, or its last annual test did),
     * never (not tested yet), overdue (a monthly or annual test is late),
     * due (soon) or ok.
     */
    public function status(): string
    {
        $monthly = $this->monthlyDueOn();

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->standingFailure() !== null => 'failed',
            $monthly === null => 'never',
            $monthly->lt(today()) || $this->annualDueOn()->lt(today()) => 'overdue',
            $monthly->lte(today()->addDays(self::DUE_SOON_DAYS)) || $this->annualDueOn()->lte(today()->addDays(self::ANNUAL_DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    /**
     * Which test is late or coming up first: "monthly" or "annual".
     */
    public function nextTestKind(): string
    {
        $monthly = $this->monthlyDueOn();

        return match (true) {
            $this->lastAnnualTest?->result === 'fail' => 'annual',
            $monthly === null || $monthly->lte($this->annualDueOn()) => 'monthly',
            default => 'annual',
        };
    }

    public function nextDueOn(): CarbonInterface
    {
        return $this->nextTestKind() === 'monthly' ? ($this->monthlyDueOn() ?? today()) : $this->annualDueOn();
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
