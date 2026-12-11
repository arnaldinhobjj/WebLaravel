<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Goods a customer sends back, from expected to settled.
 */
#[Fillable(['customer', 'order_reference', 'contact', 'reason', 'item', 'stock_item_id', 'quantity', 'details', 'status', 'received_on', 'condition', 'outcome', 'refund_cents', 'restocked_warehouse_id', 'closing_note', 'closed_on', 'created_by_id', 'inspected_by_id'])]
class CustomerReturn extends Model
{
    public const REASONS = [
        'faulty' => 'Faulty',
        'damaged' => 'Damaged in transit',
        'wrong' => 'Wrong item sent',
        'unwanted' => 'No longer wanted',
        'warranty' => 'Warranty claim',
    ];

    public const STATUSES = [
        'expected' => 'Expected',
        'received' => 'To inspect',
        'closed' => 'Settled',
        'cancelled' => 'Never arrived',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = ['expected', 'received'];

    public const CONDITIONS = ['resaleable' => 'As new, can be sold again', 'damaged' => 'Damaged', 'scrap' => 'Only fit for scrap'];

    public const OUTCOMES = [
        'refund' => 'Refunded',
        'replacement' => 'Replacement sent',
        'repair' => 'Repaired and sent back',
        'rejected' => 'Return refused',
    ];

    /** Outcomes where the goods stay with us, so resaleable ones go back on the shelf. */
    public const OUTCOMES_KEEPING_THE_GOODS = ['refund', 'replacement'];

    public const TABS = ['open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    /** Days a return can be expected before it's chased. */
    public const EXPECTED_DAYS = 14;

    /** Days a received return can wait for inspection. */
    public const INSPECT_DAYS = 3;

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
            'stock_item_id' => 'integer', 'quantity' => 'integer', 'refund_cents' => 'integer', 'restocked_warehouse_id' => 'integer',
            'created_by_id' => 'integer', 'inspected_by_id' => 'integer', 'received_on' => 'date', 'closed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function restockedWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'restocked_warehouse_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by_id');
    }

    /**
     * @param  Builder<CustomerReturn>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'open' => $query->whereIn('status', self::OPEN_STATUSES),
            'closed' => $query->whereNotIn('status', self::OPEN_STATUSES),
            default => null,
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * Expected for longer than EXPECTED_DAYS, or received and waiting for
     * inspection longer than INSPECT_DAYS.
     */
    public function isLate(): bool
    {
        return match ($this->status) {
            'expected' => $this->created_at->lt(now()->subDays(self::EXPECTED_DAYS)),
            'received' => $this->received_on !== null && $this->received_on->lt(today()->subDays(self::INSPECT_DAYS)),
            default => false,
        };
    }

    /**
     * "CR-0042".
     */
    public function number(): string
    {
        return 'CR-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
