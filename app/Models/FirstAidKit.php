<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A first aid kit somewhere on site, checked and restocked every month.
 */
#[Fillable(['name', 'location'])]
class FirstAidKit extends Model
{
    /** Kits are checked at least this often. */
    public const CHECK_EVERY_DAYS = 31;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return HasMany<FirstAidKitCheck, $this>
     */
    public function checks(): HasMany
    {
        return $this->hasMany(FirstAidKitCheck::class);
    }

    /**
     * @return HasOne<FirstAidKitCheck, $this>
     */
    public function latestCheck(): HasOne
    {
        return $this->hasOne(FirstAidKitCheck::class)->latestOfMany('checked_at');
    }

    /**
     * When the next check is due, or null when the kit has never been checked.
     */
    public function nextCheckDue(): ?CarbonInterface
    {
        return $this->latestCheck?->checked_at->copy()->startOfDay()->addDays(self::CHECK_EVERY_DAYS);
    }

    /**
     * Never checked, past its check date, or short of something at the last check.
     */
    public function needsAttention(): bool
    {
        $due = $this->nextCheckDue();

        return $due === null || $due->lt(today()) || ! $this->latestCheck->fully_stocked;
    }
}
