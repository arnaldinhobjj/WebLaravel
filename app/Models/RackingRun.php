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
 * A run of pallet racking: inspected in-house every month and by an
 * expert every year, with damage reported against it by severity.
 */
#[Fillable(['warehouse_id', 'reference', 'description', 'retired_on'])]
class RackingRun extends Model
{
    /** @var array<string, string> */
    public const INSPECTION_KINDS = ['internal' => 'Monthly in-house', 'expert' => 'Yearly expert (SEMA)'];

    public const INTERNAL_DAYS = 31;

    public const EXPERT_MONTHS = 12;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['warehouse_id' => 'integer', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<RackingInspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(RackingInspection::class)->orderByDesc('inspected_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<RackingInspection, $this>
     */
    public function lastInspection(): HasOne
    {
        return $this->hasOne(RackingInspection::class)->ofMany(['inspected_on' => 'max', 'id' => 'max']);
    }

    /**
     * @return HasOne<RackingInspection, $this>
     */
    public function lastExpertInspection(): HasOne
    {
        return $this->hasOne(RackingInspection::class)->ofMany(['inspected_on' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'expert'));
    }

    /**
     * Open damage first, worst first; then what has been repaired.
     *
     * @return HasMany<RackingDamage, $this>
     */
    public function damages(): HasMany
    {
        return $this->hasMany(RackingDamage::class)->orderByRaw('case when repaired_on is null then 0 else 1 end')
            ->orderByRaw("case severity when 'red' then 0 when 'amber' then 1 else 2 end")->orderByDesc('found_on')->orderByDesc('id');
    }

    /**
     * @return HasMany<RackingDamage, $this>
     */
    public function openDamages(): HasMany
    {
        return $this->hasMany(RackingDamage::class)->whereNull('repaired_on');
    }

    /**
     * @param  Builder<RackingRun>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    /**
     * The in-house inspection is due a month after the last inspection of
     * either kind; the expert one a year after the last expert inspection.
     */
    public function internalDueOn(): ?CarbonInterface
    {
        return $this->lastInspection?->inspected_on->copy()->addDays(self::INTERNAL_DAYS);
    }

    public function expertDueOn(): ?CarbonInterface
    {
        return $this->lastExpertInspection?->inspected_on->copy()->addMonthsNoOverflow(self::EXPERT_MONTHS);
    }

    /**
     * retired; red (red damage, or amber left past its four weeks: offload
     * and keep out of use); amber (damage to repair within four weeks);
     * never (not inspected), overdue (an inspection is late) or ok.
     */
    public function status(): string
    {
        $open = $this->openDamages;

        return match (true) {
            $this->retired_on !== null => 'retired',
            $open->contains(fn (RackingDamage $damage): bool => $damage->isRed()) => 'red',
            $open->contains(fn (RackingDamage $damage): bool => $damage->severity === 'amber') => 'amber',
            $this->lastInspection === null => 'never',
            $this->internalDueOn()->lt(today()) || $this->expertDueOn() === null || $this->expertDueOn()->lt(today()) => 'overdue',
            default => 'ok',
        };
    }
}
