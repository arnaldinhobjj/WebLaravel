<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a stock level: goods in, goods out, a move between
 * warehouses or a count. `change` is what it did to the stock in
 * `warehouse_id` (a move also adds `quantity` to `to_warehouse_id`).
 */
#[Fillable(['stock_item_id', 'kind', 'warehouse_id', 'to_warehouse_id', 'work_order_id', 'purchase_order_id', 'quantity', 'change', 'reason', 'user_id'])]
class StockMovement extends Model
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
        return ['stock_item_id' => 'integer', 'warehouse_id' => 'integer', 'to_warehouse_id' => 'integer', 'work_order_id' => 'integer', 'purchase_order_id' => 'integer', 'quantity' => 'integer', 'change' => 'integer', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /**
     * The job the parts were taken out for, or returned from.
     *
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * The order the stock arrived with.
     *
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<StockItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(StockItem::class, 'stock_item_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A short description, e.g. "Moved 5 from MAIN to VAN1".
     */
    public function summary(): string
    {
        $from = $this->warehouse?->code ?? '?';

        return match ($this->kind) {
            'in' => "Received {$this->quantity} into {$from}",
            'out' => "Took {$this->quantity} out of {$from}",
            'move' => "Moved {$this->quantity} from {$from} to ".($this->toWarehouse?->code ?? '?'),
            default => "Counted {$this->quantity} in {$from} (".($this->change >= 0 ? '+' : '−').abs($this->change).')',
        };
    }
}
