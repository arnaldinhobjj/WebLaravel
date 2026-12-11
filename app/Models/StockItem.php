<?php

namespace App\Models;

use Database\Factories\StockItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Something kept in stock, with the level below which it should be
 * reordered and who it is usually bought from.
 */
#[Fillable(['sku', 'name', 'unit', 'min_level', 'reorder_quantity', 'supplier_id', 'unit_price_cents', 'notes'])]
class StockItem extends Model
{
    /** @use HasFactory<StockItemFactory> */
    use HasFactory;

    /** @var array<string, string> */
    public const MOVEMENTS = ['in' => 'Goods in', 'out' => 'Goods out', 'move' => 'Move', 'count' => 'Count'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['min_level' => 'integer', 'reorder_quantity' => 'integer', 'supplier_id' => 'integer', 'unit_price_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return HasMany<StockLevel, $this>
     */
    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /**
     * Batches with something left, the first to expire first.
     *
     * @return HasMany<StockBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class)->where('quantity', '>', 0)->orderBy('expires_on')->orderBy('id');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->orderByDesc('id');
    }

    /**
     * Adds `on_hand`: the quantity across every warehouse, or in one.
     *
     * @param  Builder<StockItem>  $query
     */
    public function scopeWithOnHand(Builder $query, ?int $warehouseId = null): void
    {
        $query->withSum(['levels as on_hand' => fn (Builder $levels) => $levels->when($warehouseId !== null, fn (Builder $in) => $in->where('warehouse_id', $warehouseId))], 'quantity');
    }

    /**
     * Items whose total is below their minimum level.
     *
     * @param  Builder<StockItem>  $query
     */
    public function scopeLow(Builder $query): void
    {
        $query->where('min_level', '>', 0)
            ->whereRaw('min_level > coalesce((select sum(quantity) from stock_levels where stock_levels.stock_item_id = stock_items.id), 0)');
    }

    public function onHand(): int
    {
        return (int) ($this->on_hand ?? $this->levels()->sum('quantity'));
    }

    public function isLow(): bool
    {
        return $this->min_level > 0 && $this->onHand() < $this->min_level;
    }

    /**
     * How many to order to get back over the minimum: the reorder quantity,
     * or at least the shortfall.
     */
    public function suggestedOrderQuantity(): int
    {
        return max($this->reorder_quantity, $this->min_level - $this->onHand(), 1);
    }

    /**
     * Records a movement and updates the levels it touches, all or nothing,
     * optionally for a work order or the purchase order it arrived with.
     * Goods out use the batches that expire first, unless $fromBatches is
     * false because the caller has already taken them from a batch.
     *
     * @throws ValidationException when it would take out more than is there
     */
    public function record(string $kind, int $warehouseId, int $quantity, ?int $toWarehouseId, ?string $reason, ?User $by, ?int $workOrderId = null, ?int $purchaseOrderId = null, bool $fromBatches = true): StockMovement
    {
        return DB::connection($this->getConnectionName())->transaction(function () use ($kind, $warehouseId, $quantity, $toWarehouseId, $reason, $by, $workOrderId, $purchaseOrderId, $fromBatches): StockMovement {
            $level = $this->lockedLevel($warehouseId);

            $change = match ($kind) {
                'in' => $quantity,
                'count' => $quantity - $level->quantity,
                default => -$quantity,
            };

            if ($level->quantity + $change < 0) {
                throw ValidationException::withMessages(['quantity' => 'There '.($level->quantity === 1 ? 'is' : 'are')." only {$level->quantity} {$this->unit} in {$level->warehouse->name}."]);
            }

            $level->update(['quantity' => $level->quantity + $change]);

            if ($kind === 'move') {
                $destination = $this->lockedLevel((int) $toWarehouseId);
                $destination->update(['quantity' => $destination->quantity + $quantity]);
                StockBatch::move($this->id, $warehouseId, (int) $toWarehouseId, $quantity, $by?->id);
            }
            if ($kind === 'out' && $fromBatches) {
                StockBatch::take($this->id, $warehouseId, $quantity);
            }
            if ($change < 0) {
                StockBatch::trimTo($this->id, $warehouseId, $level->quantity);
            }

            return $this->movements()->create([
                'kind' => $kind,
                'warehouse_id' => $warehouseId,
                'to_warehouse_id' => $kind === 'move' ? $toWarehouseId : null,
                'work_order_id' => $workOrderId,
                'purchase_order_id' => $purchaseOrderId,
                'quantity' => $quantity,
                'change' => $change,
                'reason' => $reason,
                'user_id' => $by?->id,
            ]);
        });
    }

    private function lockedLevel(int $warehouseId): StockLevel
    {
        $level = $this->levels()->where('warehouse_id', $warehouseId)->lockForUpdate()->first()
            ?? $this->levels()->create(['warehouse_id' => $warehouseId, 'quantity' => 0]);

        return $level->load('warehouse');
    }
}
