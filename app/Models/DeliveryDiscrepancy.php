<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delivery that arrived short, over, damaged or wrong, and how the
 * supplier put it right.
 */
#[Fillable(['supplier_id', 'purchase_order_id', 'received_on', 'kind', 'item', 'quantity_expected', 'quantity_received', 'value_cents', 'details', 'status', 'raised_on', 'supplier_reference', 'outcome', 'credit_cents', 'resolved_on', 'recorded_by_id'])]
class DeliveryDiscrepancy extends Model
{
    public const KINDS = [
        'short' => 'Short delivered',
        'over' => 'Over delivered',
        'damaged' => 'Damaged',
        'wrong' => 'Wrong item',
        'missing' => 'Missing altogether',
        'paperwork' => 'Paperwork wrong or missing',
    ];

    public const STATUSES = [
        'open' => 'Not raised yet',
        'raised' => 'Raised with supplier',
        'resolved' => 'Resolved',
        'written_off' => 'Written off',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = ['open', 'raised'];

    public const OUTCOMES = [
        'credit' => 'Credit note',
        'replacement' => 'Replacement sent',
        'returned' => 'Returned to supplier',
        'accepted' => 'Kept as delivered',
    ];

    public const TABS = ['open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    /** Days a discrepancy can sit with the supplier before it's chased. */
    public const CHASE_DAYS = 7;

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
            'supplier_id' => 'integer', 'purchase_order_id' => 'integer', 'recorded_by_id' => 'integer',
            'quantity_expected' => 'integer', 'quantity_received' => 'integer', 'value_cents' => 'integer', 'credit_cents' => 'integer',
            'received_on' => 'date', 'raised_on' => 'date', 'resolved_on' => 'date',
        ];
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
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }

    /**
     * @param  Builder<DeliveryDiscrepancy>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * @param  Builder<DeliveryDiscrepancy>  $query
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
     * Raised with the supplier more than CHASE_DAYS ago and still not put right.
     */
    public function needsChasing(): bool
    {
        return $this->status === 'raised' && $this->raised_on !== null && $this->raised_on->lt(today()->subDays(self::CHASE_DAYS));
    }

    /**
     * Expected and received, e.g. "10 expected, 8 received".
     */
    public function quantities(): ?string
    {
        return match (true) {
            $this->quantity_expected !== null && $this->quantity_received !== null => "{$this->quantity_expected} expected, {$this->quantity_received} received",
            $this->quantity_expected !== null => "{$this->quantity_expected} expected",
            $this->quantity_received !== null => "{$this->quantity_received} received",
            default => null,
        };
    }
}
