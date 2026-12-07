<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item in a stocktake: how many were expected and how many were found.
 */
#[Fillable(['stocktake_id', 'stock_item_id', 'expected', 'counted'])]
class StocktakeLine extends Model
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
        return ['stocktake_id' => 'integer', 'stock_item_id' => 'integer', 'expected' => 'integer', 'counted' => 'integer'];
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    /**
     * Found minus expected, or null when not counted yet.
     */
    public function variance(): ?int
    {
        return $this->counted === null ? null : $this->counted - $this->expected;
    }
}
