<?php

namespace App\Models;

use Database\Factories\AccessCredentialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A badge, key or fob issued to a person: what it opens, until when, and
 * whether it was returned or lost.
 */
#[Fillable(['user_id', 'kind', 'number', 'all_buildings', 'issued_on', 'expires_on', 'returned_on', 'lost_on', 'issued_by_id', 'note'])]
class AccessCredential extends Model
{
    /** @use HasFactory<AccessCredentialFactory> */
    use HasFactory;

    public const KINDS = ['badge' => 'Badge', 'key' => 'Key', 'fob' => 'Fob'];

    /** Credentials running out within this many days are flagged. */
    public const EXPIRING_WITHIN_DAYS = 30;

    public const TABS = ['active' => 'In use', 'expiring' => 'Running out', 'collect' => 'To collect', 'closed' => 'Returned or lost', 'all' => 'All'];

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
            'user_id' => 'integer',
            'issued_by_id' => 'integer',
            'all_buildings' => 'boolean',
            'issued_on' => 'date',
            'expires_on' => 'date',
            'returned_on' => 'date',
            'lost_on' => 'date',
        ];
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
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    /**
     * @return BelongsToMany<Building, $this>
     */
    public function buildings(): BelongsToMany
    {
        return $this->belongsToMany(Building::class)->orderBy('name');
    }

    /**
     * Still out: neither returned nor lost.
     *
     * @param  Builder<AccessCredential>  $query
     */
    public function scopeOutstanding(Builder $query): void
    {
        $query->whereNull('returned_on')->whereNull('lost_on');
    }

    /**
     * @param  Builder<AccessCredential>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'active' => $query->outstanding()->where(fn (Builder $valid) => $valid->whereNull('expires_on')->orWhere('expires_on', '>=', today())),
            'expiring' => $query->outstanding()->whereBetween('expires_on', [today(), today()->addDays(self::EXPIRING_WITHIN_DAYS)]),
            'collect' => $query->outstanding()->where('expires_on', '<', today()),
            'closed' => $query->where(fn (Builder $closed) => $closed->whereNotNull('returned_on')->orWhereNotNull('lost_on')),
            default => null,
        };
    }

    /**
     * @return 'returned'|'lost'|'expired'|'expiring'|'active'
     */
    public function state(): string
    {
        return match (true) {
            $this->returned_on !== null => 'returned',
            $this->lost_on !== null => 'lost',
            $this->expires_on !== null && $this->expires_on->lt(today()) => 'expired',
            $this->expires_on !== null && $this->expires_on->lte(today()->addDays(self::EXPIRING_WITHIN_DAYS)) => 'expiring',
            default => 'active',
        };
    }

    /**
     * What it opens, in words.
     */
    public function areasLabel(): string
    {
        if ($this->all_buildings) {
            return 'Every building';
        }

        return $this->buildings->isEmpty() ? '—' : $this->buildings->map(fn (Building $building): string => $building->label())->implode(', ');
    }
}
