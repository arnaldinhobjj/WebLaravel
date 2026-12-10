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
 * A pressure system (an air compressor and receiver, a steam boiler, an
 * autoclave): it needs a written scheme of examination drawn up by a
 * competent person, and examinations at the intervals the scheme sets
 * (Pressure Systems Safety Regulations 2000).
 */
#[Fillable(['reference', 'name', 'kind', 'building_id', 'location', 'safe_limit_bar', 'scheme_ref', 'scheme_by', 'scheme_on', 'exam_months', 'retired_on'])]
class PressureSystem extends Model
{
    public const KINDS = ['compressor' => 'Air compressor and receiver', 'boiler' => 'Steam boiler', 'autoclave' => 'Autoclave or steriliser', 'vessel' => 'Other pressure vessel', 'pipework' => 'Steam or air pipework'];

    /**
     * Common intervals a written scheme sets.
     *
     * @var array<int, string>
     */
    public const EXAM_MONTHS = [12 => 'Every year', 14 => 'Every 14 months', 24 => 'Every 2 years', 26 => 'Every 26 months', 36 => 'Every 3 years', 48 => 'Every 4 years'];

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
        return ['building_id' => 'integer', 'safe_limit_bar' => 'float', 'scheme_on' => 'date', 'exam_months' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<PressureExamination, $this>
     */
    public function examinations(): HasMany
    {
        return $this->hasMany(PressureExamination::class)->orderByDesc('examined_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<PressureExamination, $this>
     */
    public function lastExamination(): HasOne
    {
        return $this->hasOne(PressureExamination::class)->ofMany(['examined_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<PressureSystem>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function hasScheme(): bool
    {
        return filled($this->scheme_ref) && filled($this->scheme_by);
    }

    public function nextDueOn(): ?CarbonInterface
    {
        return $this->lastExamination?->examined_on->copy()->addMonthsNoOverflow($this->exam_months);
    }

    /**
     * retired, unsafe (its last examination found it unsafe: do not use),
     * repairs (repairs from the last examination are past their date),
     * no_scheme (no written scheme of examination), never (not examined
     * yet), overdue, due (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $due = $this->nextDueOn();
        $last = $this->lastExamination;

        return match (true) {
            $this->retired_on !== null => 'retired',
            $last?->result === 'unsafe' => 'unsafe',
            $last !== null && $last->repairsAreLate() => 'repairs',
            ! $this->hasScheme() => 'no_scheme',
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
