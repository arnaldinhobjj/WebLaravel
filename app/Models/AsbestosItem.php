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
 * A known or presumed asbestos-containing material on the register.
 */
#[Fillable(['reference', 'material', 'building_id', 'location', 'identified', 'condition', 'risk', 'action', 'reinspect_months', 'removed_on'])]
class AsbestosItem extends Model
{
    /** @var array<string, string> */
    public const IDENTIFIED = ['presumed' => 'Presumed', 'confirmed' => 'Confirmed by sample'];

    /** @var array<string, string> */
    public const CONDITIONS = ['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor', 'damaged' => 'Damaged'];

    /** @var array<string, string> */
    public const RISKS = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High'];

    /** @var array<int, string> */
    public const REINSPECT_MONTHS = [6 => 'Every 6 months', 12 => 'Every year'];

    /** Days ahead that a re-inspection counts as due soon. */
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
        return ['building_id' => 'integer', 'reinspect_months' => 'integer', 'removed_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<AsbestosInspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(AsbestosInspection::class)->orderByDesc('inspected_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<AsbestosInspection, $this>
     */
    public function lastInspection(): HasOne
    {
        return $this->hasOne(AsbestosInspection::class)->ofMany(['inspected_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<AsbestosItem>  $query
     */
    public function scopeInPlace(Builder $query): void
    {
        $query->whereNull('removed_on');
    }

    /**
     * The condition at the last inspection, else as first recorded.
     */
    public function currentCondition(): string
    {
        return $this->lastInspection?->condition ?? $this->condition;
    }

    /**
     * When it next needs looking at: from the last inspection, else from
     * when it went on the register.
     */
    public function nextDueOn(): CarbonInterface
    {
        $from = $this->lastInspection?->inspected_on ?? $this->created_at->copy()->startOfDay();

        return $from->copy()->addMonthsNoOverflow($this->reinspect_months);
    }

    /**
     * removed, damaged (poor or damaged: needs action), overdue, due (within
     * DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        return match (true) {
            $this->removed_on !== null => 'removed',
            in_array($this->currentCondition(), ['poor', 'damaged'], true) => 'damaged',
            $this->nextDueOn()->lt(today()) => 'overdue',
            $this->nextDueOn()->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
