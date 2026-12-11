<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A domain name or certificate that runs out on a date, with who looks
 * after it and whether it renews by itself.
 */
#[Fillable(['kind', 'name', 'provider', 'expires_on', 'auto_renews', 'owner_id', 'used_for', 'status', 'retired_on', 'retired_reason'])]
class ItRenewal extends Model
{
    public const KINDS = ['domain' => 'Domain name', 'certificate' => 'TLS certificate', 'code_signing' => 'Code signing certificate', 'other' => 'Other'];

    /**
     * Days before expiry when it counts as expiring soon.
     */
    public const SOON_DAYS = 30;

    public const DOMAIN_PATTERN = '/^(\*\.)?([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i';

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'auto_renews' => 'boolean', 'expires_on' => 'date', 'retired_on' => 'date'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<ItRenewalLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(ItRenewalLog::class)->orderByDesc('renewed_on')->orderByDesc('id');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isExpired(): bool
    {
        return $this->isActive() && $this->expires_on->lt(today());
    }

    public function isExpiringSoon(): bool
    {
        return $this->isActive() && ! $this->isExpired() && $this->expires_on->lte(today()->addDays(self::SOON_DAYS));
    }

    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expires_on, false);
    }
}
