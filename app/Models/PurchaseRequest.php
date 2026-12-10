<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something someone needs bought, until purchasing order it or decline it.
 */
#[Fillable(['requested_by_id', 'item', 'quantity', 'estimate_cents', 'needed_by', 'reason', 'link', 'supplier_id', 'status', 'decided_by_id', 'decided_at', 'decision_note', 'purchase_order_id'])]
class PurchaseRequest extends Model
{
    public const STATUSES = [
        'pending' => 'Waiting',
        'ordered' => 'Ordered',
        'declined' => 'Declined',
        'withdrawn' => 'Withdrawn',
    ];

    public const TABS = ['waiting' => 'Waiting', 'mine' => 'Mine', 'done' => 'Done', 'all' => 'All'];

    /** Working days a request can wait before purchasing are reminded. */
    public const WAITING_DAYS = 3;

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
            'requested_by_id' => 'integer', 'quantity' => 'integer', 'estimate_cents' => 'integer', 'supplier_id' => 'integer',
            'decided_by_id' => 'integer', 'purchase_order_id' => 'integer', 'needed_by' => 'date', 'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * Everything for those who manage requests, otherwise only their own.
     *
     * @param  Builder<PurchaseRequest>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->hasPermission('purchase_requests.manage')) {
            $query->where('requested_by_id', $user->id);
        }
    }

    /**
     * @param  Builder<PurchaseRequest>  $query
     */
    public function scopeInTab(Builder $query, string $tab, User $me): void
    {
        match ($tab) {
            'waiting' => $query->where('status', 'pending'),
            'mine' => $query->where('requested_by_id', $me->id),
            'done' => $query->where('status', '!=', 'pending'),
            default => null,
        };
    }

    public function isVisibleTo(User $user): bool
    {
        return $this->requested_by_id === $user->id || $user->hasPermission('purchase_requests.manage');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Waiting since before the last WAITING_DAYS working days.
     */
    public function isWaitingTooLong(): bool
    {
        return $this->isPending() && $this->created_at->lt(today()->subWeekdays(self::WAITING_DAYS));
    }

    /**
     * "REQ-0042".
     */
    public function number(): string
    {
        return 'REQ-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
