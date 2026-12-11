<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item going back to the supplier on a return.
 */
#[Fillable(['supplier_return_id', 'stock_item_id', 'description', 'quantity', 'unit_cents'])]
class SupplierReturnLine extends Model
{
    public $timestamps = false;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['supplier_return_id' => 'integer', 'stock_item_id' => 'integer', 'quantity' => 'integer', 'unit_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }
}
