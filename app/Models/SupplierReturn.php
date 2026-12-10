<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Goods going back to a supplier: asked for, authorised by the supplier,
 * sent, and credited (or closed without a credit).
 */
#[Fillable(['supplier_id', 'delivery_discrepancy_id', 'reason', 'status', 'rma_reference', 'authorised_on', 'warehouse_id', 'carrier', 'tracking_number', 'sent_on', 'credit_cents', 'closed_on', 'notes', 'created_by_id'])]
class SupplierReturn extends Model
{
    public const REASONS = [
        'faulty' => 'Faulty',
        'damaged' => 'Arrived damaged',
        'wrong' => 'Wrong item sent',
        'surplus' => 'Not needed',
        'warranty' => 'Warranty repair',
    ];

    public const STATUSES = [
        'requested' => 'Waiting for authorisation',
        'authorised' => 'Authorised, to send',
        'sent' => 'Sent, waiting for credit',
        'credited' => 'Credited',
        'closed' => 'Closed',
    ];

    /** @var list<string> */
    public const OPEN_STATUSES = ['requested', 'authorised', 'sent'];

    public const TABS = ['open' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    /** Most items on one return. */
    public const MAX_LINES = 20;

    /** Days an authorised return can wait to be sent before it's chased. */
    public const SEND_WITHIN_DAYS = 7;

    /** Days after sending that a missing credit is chased. */
    public const CREDIT_WITHIN_DAYS = 30;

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
            'supplier_id' => 'integer', 'delivery_discrepancy_id' => 'integer', 'warehouse_id' => 'integer', 'created_by_id' => 'integer', 'credit_cents' => 'integer',
            'authorised_on' => 'date', 'sent_on' => 'date', 'closed_on' => 'date',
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
     * @return BelongsTo<DeliveryDiscrepancy, $this>
     */
    public function discrepancy(): BelongsTo
    {
        return $this->belongsTo(DeliveryDiscrepancy::class, 'delivery_discrepancy_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return HasMany<SupplierReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierReturnLine::class)->orderBy('id');
    }

    /**
     * @param  Builder<SupplierReturn>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * @param  Builder<SupplierReturn>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'open' => $query->whereIn('status', self::OPEN_STATUSES),
            'closed' => $query->whereNotIn('status', self::OPEN_STATUSES),
            default => null,
        };
    }

    /**
     * RTN-0007.
     */
    public function number(): string
    {
        return 'RTN-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    /**
     * What the goods on it are worth, where prices are known.
     */
    public function valueCents(): int
    {
        return (int) $this->lines->sum(fn (SupplierReturnLine $line): int => $line->quantity * (int) $line->unit_cents);
    }

    /**
     * Authorised but not sent within SEND_WITHIN_DAYS, or sent with no
     * credit within CREDIT_WITHIN_DAYS.
     */
    public function isLate(): bool
    {
        return match ($this->status) {
            'authorised' => $this->authorised_on !== null && $this->authorised_on->lt(today()->subDays(self::SEND_WITHIN_DAYS)),
            'sent' => $this->sent_on !== null && $this->sent_on->lt(today()->subDays(self::CREDIT_WITHIN_DAYS)),
            default => false,
        };
    }
}
