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
 * A defibrillator (AED): where it is, when its pads and battery expire,
 * and the weekly checks that it is ready to use.
 */
#[Fillable(['reference', 'building_id', 'location', 'model', 'outside', 'pads_expire_on', 'battery_expires_on', 'retired_on'])]
class Defibrillator extends Model
{
    /**
     * What a weekly check looks at. Each must hold for the check to pass.
     *
     * @var array<string, string>
     */
    public const CHECKS = [
        'ready' => 'Status indicator shows ready',
        'pads' => 'Pads sealed, connected and in date',
        'battery' => 'Battery in date, no low battery warning',
        'cabinet' => 'Cabinet opens, alarm and code work',
        'kit' => 'Rescue kit there: razor, scissors, gloves, face shield',
        'sign' => 'Sign visible and nothing blocking it',
    ];

    public const CHECK_DAYS = 7;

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
        return [
            'building_id' => 'integer', 'outside' => 'boolean',
            'pads_expire_on' => 'date', 'battery_expires_on' => 'date', 'retired_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<DefibrillatorCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(DefibrillatorCheck::class)->orderByDesc('checked_on')->orderByDesc('id');
    }

    /**
     * @return HasOne<DefibrillatorCheck, $this>
     */
    public function lastCheck(): HasOne
    {
        return $this->hasOne(DefibrillatorCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * @param  Builder<Defibrillator>  $query
     */
    public function scopeInUse(Builder $query): void
    {
        $query->whereNull('retired_on');
    }

    public function nextCheckOn(): ?CarbonInterface
    {
        return $this->lastCheck?->checked_on->copy()->addDays(self::CHECK_DAYS);
    }

    /**
     * Whichever of the pads and battery runs out first, as [what, date],
     * or null when neither date is known.
     *
     * @return array{0: string, 1: CarbonInterface}|null
     */
    public function firstExpiry(): ?array
    {
        return collect(['Pads' => $this->pads_expire_on, 'Battery' => $this->battery_expires_on])
            ->filter()->sort()->map(fn (CarbonInterface $date, string $what): array => [$what, $date])->first();
    }

    /**
     * retired, failed (its last check found a fault), expired (pads or
     * battery out of date), never (not checked yet), overdue (no check in
     * the last CHECK_DAYS), expiring (pads or battery run out within
     * EXPIRY_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        $next = $this->nextCheckOn();
        $expiry = $this->firstExpiry()[1] ?? null;

        return match (true) {
            $this->retired_on !== null => 'retired',
            $this->lastCheck !== null && ! $this->lastCheck->passed => 'failed',
            $expiry !== null && $expiry->lt(today()) => 'expired',
            $next === null => 'never',
            $next->lt(today()) => 'overdue',
            $expiry !== null && $expiry->lte(today()->addDays(self::EXPIRY_SOON_DAYS)) => 'expiring',
            default => 'ok',
        };
    }

    public function place(): string
    {
        return collect([$this->building?->name, $this->location])->filter()->implode(' · ');
    }
}
