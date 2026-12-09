<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stationery or consumables someone has asked stores for.
 */
#[Fillable(['user_id', 'item', 'quantity', 'note', 'status', 'handled_by_id', 'handled_at', 'response'])]
class SupplyRequest extends Model
{
    public const STATUSES = ['waiting' => 'Waiting', 'fulfilled' => 'Fulfilled', 'declined' => 'Declined', 'cancelled' => 'Cancelled'];

    /** Days a request can wait before stores are reminded about it. */
    public const WAITING_DAYS = 2;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'quantity' => 'integer', 'handled_by_id' => 'integer', 'handled_at' => 'datetime'];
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
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_id');
    }

    /**
     * @param  Builder<SupplyRequest>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', 'waiting');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
