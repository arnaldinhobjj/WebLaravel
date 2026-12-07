<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A parcel or letter that arrived at reception for someone, and who took
 * it away.
 */
#[Fillable(['user_id', 'size', 'carrier', 'tracking', 'sender', 'shelf', 'note', 'received_at', 'received_by_id', 'collected_at', 'collected_by', 'handed_over_by_id'])]
class Parcel extends Model
{
    /** @var array<string, string> */
    public const SIZES = ['letter' => 'Letter', 'small' => 'Small parcel', 'large' => 'Large parcel', 'pallet' => 'Pallet or crate'];

    /** @var array<string, string> */
    public const TABS = ['waiting' => 'Waiting', 'collected' => 'Collected'];

    /** Waiting longer than this many days counts as overdue for collection. */
    public const COLLECT_WITHIN_DAYS = 3;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'received_by_id' => 'integer', 'handed_over_by_id' => 'integer', 'received_at' => 'datetime', 'collected_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handedOverBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_by_id');
    }

    /**
     * @param  Builder<Parcel>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('collected_at');
    }

    /**
     * @param  Builder<Parcel>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'waiting' => $query->waiting(),
            'collected' => $query->whereNotNull('collected_at'),
            default => null,
        };
    }

    public function sizeLabel(): string
    {
        return self::SIZES[$this->size] ?? $this->size;
    }

    /**
     * "Small parcel from Screwfix (DPD)".
     */
    public function label(): string
    {
        return $this->sizeLabel().($this->sender ? " from {$this->sender}" : '').($this->carrier ? " ({$this->carrier})" : '');
    }

    public function isOverdue(): bool
    {
        return $this->collected_at === null && $this->received_at->lt(now()->subDays(self::COLLECT_WITHIN_DAYS));
    }
}
