<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A site safety induction, for a member of staff or a named contractor from
 * a company. It lasts twelve months and is then renewed.
 */
#[Fillable(['user_id', 'contractor_name', 'company', 'inducted_on', 'expires_on', 'inducted_by_id', 'note'])]
class SiteInduction extends Model
{
    public const VALID_MONTHS = 12;

    /** Inductions this close to expiring are flagged, in days. */
    public const EXPIRING_DAYS = 30;

    /**
     * @var array<string, string>
     */
    public const FILTERS = ['all' => 'All', 'expiring' => 'Expiring soon', 'expired' => 'Expired'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'inducted_by_id' => 'integer', 'inducted_on' => 'date', 'expires_on' => 'date'];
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
    public function inductedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inducted_by_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeExpiring(Builder $query): void
    {
        $query->whereBetween('expires_on', [today()->toDateString(), today()->addDays(self::EXPIRING_DAYS)->toDateString()]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->where('expires_on', '<', today()->toDateString());
    }

    public function isContractor(): bool
    {
        return $this->user_id === null;
    }

    public function name(): string
    {
        return $this->isContractor() ? (string) $this->contractor_name : ($this->user?->name ?? 'Former member of staff');
    }

    public function isExpired(): bool
    {
        return $this->expires_on->lt(today());
    }

    public function isExpiringSoon(): bool
    {
        return ! $this->isExpired() && $this->expires_on->lte(today()->addDays(self::EXPIRING_DAYS));
    }
}
