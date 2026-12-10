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
 * An eyewash station, drench shower or spill kit. Plumbed eyewashes and
 * showers are flushed weekly; bottle stations and spill kits are checked
 * monthly, and their contents have an expiry date.
 */
#[Fillable(['reference', 'kind', 'building_id', 'location', 'expires_on', 'retired_on'])]
class SafetyStation extends Model
{
    /** @var array<string, string> */
    public const KINDS = [
        'eyewash_plumbed' => 'Plumbed eyewash',
        'eyewash_bottles' => 'Eyewash bottle station',
        'drench_shower' => 'Drench shower',
        'spill_general' => 'General spill kit',
        'spill_oil' => 'Oil spill kit',
        'spill_chemical' => 'Chemical spill kit',
    ];

    /**
     * The kinds that are run through every week to keep the water fresh.
     *
     * @var list<string>
     */
    public const FLUSHED = ['eyewash_plumbed', 'drench_shower'];

    /**
     * Every point a check can look at; which ones apply depends on the kind.
     *
     * @var array<string, string>
     */
    public const CHECKS = [
        'flows' => 'Runs clean and steady for a full flush',
        'covers' => 'Caps or covers on, nozzles clean',
        'sealed_bottles' => 'Bottles sealed and full',
        'bottles_in_date' => 'Bottles in date',
        'stocked' => 'Pads, socks, pillows and bags all there',
        'seal' => 'Tag seal intact, or restocked after use',
        'ppe' => 'Gloves and goggles in the kit',
        'access' => 'Easy to reach, nothing in the way',
        'sign' => 'Sign in place and visible',
    ];

    public const EXPIRY_SOON_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'expires_on' => 'date', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<SafetyStationCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(SafetyStationCheck::class)->orderByDesc('checked_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<SafetyStationCheck, $this>
     */
    public function lastCheck(): HasOne
    {
        return $this->hasOne(SafetyStationCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<SafetyStation>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    public function isFlushed(): bool
    {
        return in_array($this->kind, self::FLUSHED, true);
    }

    public function isSpillKit(): bool
    {
        return str_starts_with($this->kind, 'spill_');
    }

    /**
     * The points a check of this kind looks at.
     *
     * @return array<string, string>
     */
    public function checkList(): array
    {
        $keys = match (true) {
            $this->isFlushed() => ['flows', 'covers'],
            $this->isSpillKit() => ['stocked', 'seal', 'ppe'],
            default => ['sealed_bottles', 'bottles_in_date'],
        };

        return array_intersect_key(self::CHECKS, array_flip([...$keys, 'access', 'sign']));
    }

    /**
     * "Flush weekly" or "Check monthly".
     */
    public function cadence(): string
    {
        return $this->isFlushed() ? 'Flush weekly' : 'Check monthly';
    }

    public function nextCheckOn(): ?CarbonInterface
    {
        $last = $this->lastCheck?->checked_on->copy();

        return $this->isFlushed() ? $last?->addDays(7) : $last?->addMonthNoOverflow();
    }

    /**
     * retired, failed (its last check found a fault), expired (contents out
     * of date), never (not checked yet), overdue, due (within a day for
     * weekly flushes, a week for monthly checks), expiring (contents run out
     * within EXPIRY_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $next = $this->nextCheckOn();

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastCheck !== null && ! $this->lastCheck->passed => 'failed',
            $this->expires_on !== null && $this->expires_on->lt(today()) => 'expired',
            $next === null => 'never',
            $next->lt(today()) => 'overdue',
            $next->lte(today()->addDays($this->isFlushed() ? 1 : 7)) => 'due',
            $this->expires_on !== null && $this->expires_on->lte(today()->addDays(self::EXPIRY_SOON_DAYS)) => 'expiring',
            default => 'ok',
        };
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
