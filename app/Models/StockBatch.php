<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A batch of a stock item in a warehouse, with its lot number and expiry
 * date. Stock going out uses the batches that expire first.
 */
#[Fillable(['stock_item_id', 'warehouse_id', 'lot_number', 'expires_on', 'quantity', 'received_on', 'created_by_id'])]
class StockBatch extends Model
{
    /** Days before expiry that a batch is flagged. */
    public const EXPIRING_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['stock_item_id' => 'integer', 'warehouse_id' => 'integer', 'quantity' => 'integer', 'created_by_id' => 'integer', 'expires_on' => 'date', 'received_on' => 'date'];
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Batches with something left that have expired or expire within
     * EXPIRING_DAYS.
     *
     * @param  Builder<StockBatch>  $query
     */
    public function scopeExpiring(Builder $query): void
    {
        $query->where('quantity', '>', 0)->whereDate('expires_on', '<=', today()->addDays(self::EXPIRING_DAYS));
    }

    public function isExpired(): bool
    {
        return $this->expires_on->lt(today());
    }

    /**
     * Whole days until it expires, 0 on its last day.
     */
    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->expires_on, false);
    }

    public function expiresSoon(): bool
    {
        return ! $this->isExpired() && $this->expires_on->lte(today()->addDays(self::EXPIRING_DAYS));
    }

    /**
     * Adds stock to the batch with this lot and expiry in the warehouse, or
     * starts one.
     */
    public static function receive(int $itemId, int $warehouseId, string $lot, string $expiresOn, int $quantity, ?int $byId): self
    {
        $batch = self::where('stock_item_id', $itemId)->where('warehouse_id', $warehouseId)->where('lot_number', $lot)->whereDate('expires_on', $expiresOn)->lockForUpdate()->first();
        if ($batch !== null) {
            $batch->update(['quantity' => $batch->quantity + $quantity]);

            return $batch;
        }

        return self::create(['stock_item_id' => $itemId, 'warehouse_id' => $warehouseId, 'lot_number' => $lot, 'expires_on' => $expiresOn, 'quantity' => $quantity, 'received_on' => today(), 'created_by_id' => $byId]);
    }

    /**
     * Takes up to $quantity from the item's batches in the warehouse, the
     * first to expire first, and returns what came from each.
     *
     * @return list<array{batch: StockBatch, taken: int}>
     */
    public static function take(int $itemId, int $warehouseId, int $quantity): array
    {
        $taken = [];
        foreach (self::where('stock_item_id', $itemId)->where('warehouse_id', $warehouseId)->where('quantity', '>', 0)->orderBy('expires_on')->orderBy('id')->lockForUpdate()->get() as $batch) {
            if ($quantity <= 0) {
                break;
            }
            $amount = min($batch->quantity, $quantity);
            $batch->update(['quantity' => $batch->quantity - $amount]);
            $taken[] = ['batch' => $batch, 'taken' => $amount];
            $quantity -= $amount;
        }

        return $taken;
    }

    /**
     * Keeps the batches in a warehouse within its stock level after stock
     * goes out or is counted down, using up the first to expire.
     */
    public static function trimTo(int $itemId, int $warehouseId, int $level): void
    {
        $batched = (int) self::where('stock_item_id', $itemId)->where('warehouse_id', $warehouseId)->sum('quantity');
        if ($batched > $level) {
            self::take($itemId, $warehouseId, $batched - $level);
        }
    }

    /**
     * Moves batched stock with a move between warehouses, the first to
     * expire first, keeping lot numbers and expiry dates.
     */
    public static function move(int $itemId, int $fromWarehouseId, int $toWarehouseId, int $quantity, ?int $byId): void
    {
        foreach (self::take($itemId, $fromWarehouseId, $quantity) as ['batch' => $batch, 'taken' => $amount]) {
            self::receive($itemId, $toWarehouseId, $batch->lot_number, $batch->expires_on->toDateString(), $amount, $byId);
        }
    }
}
