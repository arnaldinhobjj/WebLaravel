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
 * A fire door, inspected against the standard checklist every three or
 * six months.
 */
#[Fillable(['reference', 'building_id', 'location', 'rating', 'inspect_months', 'retired_on'])]
class FireDoor extends Model
{
    /** @var array<string, string> */
    public const RATINGS = ['FD30' => 'FD30 (30 minutes)', 'FD60' => 'FD60 (60 minutes)', 'FD90' => 'FD90 (90 minutes)', 'FD120' => 'FD120 (120 minutes)'];

    /** @var array<int, string> */
    public const INSPECT_MONTHS = [6 => 'Every 6 months', 3 => 'Every 3 months (heavy use)'];

    /**
     * What an inspection checks. Each must hold for the door to pass.
     *
     * @var array<string, string>
     */
    public const CHECKS = [
        'closes' => 'Closes fully and latches from any angle',
        'gaps' => 'Gaps 4 mm or less round the sides and top',
        'seals' => 'Intumescent strips and smoke seals intact',
        'hinges' => 'Hinges firm, no missing screws',
        'leaf' => 'Door leaf, frame and any glass undamaged',
        'signs' => '“Fire door keep shut” sign in place',
        'not_propped' => 'Not wedged or propped open',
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
     * @return HasMany<FireDoorInspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(FireDoorInspection::class)->orderByDesc('inspected_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<FireDoorInspection, $this>
     */
    public function lastInspection(): HasOne
    {
        return $this->hasOne(FireDoorInspection::class)->ofMany(['inspected_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<FireDoor>  $query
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
     * retired, failed (its last inspection found faults), never (not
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

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
