<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Counting everything in a warehouse. Lines keep what the system expected
 * when the count started; applying it records a count movement for every
 * item that was counted, which sets the level to what was found.
 */
#[Fillable(['warehouse_id', 'status', 'started_by_id', 'finished_by_id', 'finished_at'])]
class Stocktake extends Model
{
    /** @var array<string, string> */
    public const STATUSES = ['open' => 'Counting', 'applied' => 'Applied', 'cancelled' => 'Cancelled'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['warehouse_id' => 'integer', 'started_by_id' => 'integer', 'finished_by_id' => 'integer', 'finished_at' => 'datetime'];
    }

    /**
     * Starts a count of the warehouse with a line for every stock item and
     * how many the system thinks are there now.
     *
     * @throws ValidationException when the warehouse is already being counted
     */
    public static function start(Warehouse $warehouse, User $by): self
    {
        return DB::connection((new self)->getConnectionName())->transaction(function () use ($warehouse, $by): self {
            Warehouse::whereKey($warehouse->id)->lockForUpdate()->first();
            if (self::where('warehouse_id', $warehouse->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['warehouse_id' => "{$warehouse->name} is already being counted."]);
            }

            $stocktake = self::create(['warehouse_id' => $warehouse->id, 'status' => 'open', 'started_by_id' => $by->id]);
            $levels = StockLevel::where('warehouse_id', $warehouse->id)->pluck('quantity', 'stock_item_id');
            $stocktake->lines()->createMany(StockItem::orderBy('name')->pluck('id')->map(fn (int $itemId): array => [
                'stock_item_id' => $itemId,
                'expected' => (int) ($levels[$itemId] ?? 0),
            ])->all());

            return $stocktake;
        });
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
    public function startedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by_id');
    }

    /**
     * @return HasMany<StocktakeLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StocktakeLine::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function reference(): string
    {
        return 'Stocktake #'.$this->id;
    }

    /**
     * Records the counted lines as count movements and closes the stocktake.
     *
     * @return int how many levels changed
     */
    public function apply(User $by): int
    {
        return DB::connection($this->getConnectionName())->transaction(function () use ($by): int {
            $fresh = self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isOpen()) {
                throw ValidationException::withMessages(['counted' => 'This stocktake is already finished.']);
            }

            $changed = 0;
            foreach ($this->lines()->whereNotNull('counted')->with('item')->get() as $line) {
                $movement = $line->item->record('count', $this->warehouse_id, $line->counted, null, $this->reference(), $by);
                $changed += $movement->change !== 0 ? 1 : 0;
            }
            $this->update(['status' => 'applied', 'finished_by_id' => $by->id, 'finished_at' => now()]);

            return $changed;
        });
    }
}
