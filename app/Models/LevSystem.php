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
 * A local exhaust ventilation system: a hood, booth or arm that takes
 * dust, fume or vapour away, and must be thoroughly examined and tested
 * at least every 14 months (COSHH regulation 9).
 */
#[Fillable(['reference', 'name', 'controls', 'building_id', 'location', 'design_velocity', 'exam_months', 'retired_on'])]
class LevSystem extends Model
{
    /**
     * COSHH schedule 4 sets shorter intervals for some processes.
     *
     * @var array<int, string>
     */
    public const EXAM_MONTHS = [14 => 'Every 14 months', 12 => 'Every year', 6 => 'Every 6 months', 1 => 'Every month'];

    /** Days ahead that an examination counts as due soon. */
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
        return ['building_id' => 'integer', 'design_velocity' => 'float', 'exam_months' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<LevExamination, $this>
     */
    public function examinations(): HasMany
    {
        return $this->hasMany(LevExamination::class)->orderByDesc('examined_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<LevExamination, $this>
     */
    public function lastExamination(): HasOne
    {
        return $this->hasOne(LevExamination::class)->ofMany(['examined_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<LevSystem>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    public function nextDueOn(): ?CarbonInterface
    {
        return $this->lastExamination?->examined_on->copy()->addMonthsNoOverflow($this->exam_months);
    }

    /**
     * retired, failed (its last examination failed), never (not examined
     * yet), overdue, due (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $due = $this->nextDueOn();

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastExamination !== null && ! $this->lastExamination->passed => 'failed',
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
