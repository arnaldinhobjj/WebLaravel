<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a purchase order: what, how many and the price of one, in cents.
 * A line for a stock item books what arrives into a warehouse.
 */
#[Fillable(['description', 'stock_item_id', 'quantity', 'received_quantity', 'unit_price_cents', 'position'])]
class PurchaseOrderLine extends Model
{
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['purchase_order_id' => 'integer', 'stock_item_id' => 'integer', 'quantity' => 'integer', 'received_quantity' => 'integer', 'unit_price_cents' => 'integer', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /**
     * How many have still to arrive.
     */
    public function outstanding(): int
    {
        return max(0, $this->quantity - $this->received_quantity);
    }

    public function totalCents(): int
    {
        return $this->quantity * $this->unit_price_cents;
    }
}
