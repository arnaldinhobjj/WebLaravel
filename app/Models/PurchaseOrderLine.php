<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a purchase order: what, how many and the price of one, in cents.
 */
#[Fillable(['description', 'quantity', 'unit_price_cents', 'position'])]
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
        return ['purchase_order_id' => 'integer', 'quantity' => 'integer', 'unit_price_cents' => 'integer', 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function totalCents(): int
    {
        return $this->quantity * $this->unit_price_cents;
    }
}
