<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A check of someone's driving licence with the DVLA. Checked every six
 * months, or every three once they have six or more penalty points.
 */
#[Fillable(['user_id', 'checked_on', 'valid', 'categories', 'points', 'licence_expires_on', 'notes', 'checked_by_id'])]
class DrivingLicenceCheck extends Model
{
    public const CHECK_MONTHS = 6;

    public const HIGH_POINTS = 6;

    public const HIGH_POINTS_CHECK_MONTHS = 3;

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
        return ['user_id' => 'integer', 'checked_on' => 'date', 'valid' => 'boolean', 'points' => 'integer', 'licence_expires_on' => 'date', 'checked_by_id' => 'integer'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by_id');
    }

    public function nextCheckOn(): CarbonInterface
    {
        return $this->checked_on->copy()->addMonthsNoOverflow($this->points >= self::HIGH_POINTS ? self::HIGH_POINTS_CHECK_MONTHS : self::CHECK_MONTHS);
    }

    /**
     * invalid (not allowed to drive), expired (photocard ran out), overdue
     * (next check passed), due (within DUE_SOON_DAYS) or ok.
     */
    public function status(): string
    {
        return match (true) {
            ! $this->valid => 'invalid',
            $this->licence_expires_on !== null && $this->licence_expires_on->lt(today()) => 'expired',
            $this->nextCheckOn()->lt(today()) => 'overdue',
            $this->nextCheckOn()->lte(today()->addDays(self::DUE_SOON_DAYS)) => 'due',
            default => 'ok',
        };
    }
}
