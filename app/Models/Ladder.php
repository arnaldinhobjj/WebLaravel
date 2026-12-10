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
 * A ladder or set of steps, given a detailed inspection every three or six
 * months. One that fails is taken out of use until it is repaired.
 */
#[Fillable(['reference', 'kind', 'building_id', 'location', 'inspect_months', 'retired_on'])]
class Ladder extends Model
{
    /** @var array<string, string> */
    public const KINDS = [
        'stepladder' => 'Stepladder',
        'leaning' => 'Leaning ladder',
        'extension' => 'Extension ladder',
        'platform' => 'Platform steps',
        'kick_stool' => 'Kick stool',
    ];

    /** @var array<int, string> */
    public const INSPECT_MONTHS = [6 => 'Every 6 months', 3 => 'Every 3 months (heavy use)'];

    /**
     * What a detailed inspection checks. Each must hold for the ladder to
     * pass.
     *
     * @var array<string, string>
     */
    public const CHECKS = [
        'stiles' => 'Stiles straight, not bent, split or cracked',
        'feet' => 'Feet present, not worn or damaged',
        'rungs' => 'Rungs or treads firm, clean and not bent or worn',
        'locks' => 'Locking bars, catches and hinges work',
        'platform' => 'Platform and top not split or buckled',
        'label' => 'Label and reference readable',
    ];

    public const DUE_SOON_DAYS = 14;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'inspect_months' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<LadderInspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(LadderInspection::class)->orderByDesc('inspected_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<LadderInspection, $this>
     */
    public function lastInspection(): HasOne
    {
        return $this->hasOne(LadderInspection::class)->ofMany(['inspected_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<Ladder>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    public function nextDueOn(): ?CarbonInterface
    {
        return $this->lastInspection?->inspected_on->copy()->addMonthsNoOverflow($this->inspect_months);
    }

    /**
     * retired, failed (its last inspection found defects), never (not
     * inspected yet), overdue, due (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $due = $this->nextDueOn();

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastInspection !== null && ! $this->lastInspection->passed => 'failed',
            $due === null => 'never',
            $due->lt(today()) => 'overdue',
            $due->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    /**
     * Whether it may be climbed: in date and not failed.
     */
    public function isSafeToUse(): bool
    {
        return in_array($this->status(), ['ok', 'due'], true);
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
