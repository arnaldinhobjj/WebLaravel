<?php

namespace App\Models;

use Database\Factories\ParkingPermitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A permit for one vehicle to park in one car park, for a member of staff
 * or a named visitor or contractor, between two dates.
 */
#[Fillable(['registration', 'vehicle', 'user_id', 'holder_name', 'car_park', 'valid_from', 'valid_until', 'issued_by_id', 'revoked_at', 'revoked_by_id', 'revoke_reason'])]
class ParkingPermit extends Model
{
    /** @use HasFactory<ParkingPermitFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const CAR_PARKS = ['main' => 'Main car park', 'north' => 'North yard', 'visitor' => 'Visitor bays', 'accessible' => 'Accessible bays'];

    /** @var array<string, string> */
    public const TABS = ['valid' => 'Valid', 'expired' => 'Expired', 'revoked' => 'Revoked', 'all' => 'All'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'issued_by_id' => 'integer', 'revoked_by_id' => 'integer', 'valid_from' => 'date', 'valid_until' => 'date', 'revoked_at' => 'datetime'];
    }

    /**
     * "ab12 cde" becomes "AB12CDE", so searches and duplicates ignore spacing.
     */
    public static function normaliseRegistration(string $registration): string
    {
        return mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $registration) ?? '');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_id');
    }

    /**
     * Not revoked and not yet past its end date (it may not have started).
     *
     * @param  Builder<ParkingPermit>  $query
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('valid_until', '>=', today()->toDateString());
    }

    /**
     * @param  Builder<ParkingPermit>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'valid' => $query->current(),
            'expired' => $query->whereNull('revoked_at')->where('valid_until', '<', today()->toDateString()),
            'revoked' => $query->whereNotNull('revoked_at'),
            default => null,
        };
    }

    /**
     * 'revoked', 'expired', 'upcoming' or 'valid'.
     */
    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => 'revoked',
            $this->valid_until->lt(today()) => 'expired',
            $this->valid_from->gt(today()) => 'upcoming',
            default => 'valid',
        };
    }

    public function holderLabel(): string
    {
        return $this->holder?->name ?? $this->holder_name ?? '—';
    }

    public function carParkLabel(): string
    {
        return self::CAR_PARKS[$this->car_park] ?? $this->car_park;
    }
}
