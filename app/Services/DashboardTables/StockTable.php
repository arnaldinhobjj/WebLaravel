<?php

namespace App\Services\DashboardTables;

use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Stock items and how many are left, for people who can see stock. Starts
 * on the items below their minimum.
 */
class StockTable extends TableSource
{
    public function key(): string
    {
        return 'stock';
    }

    public function label(): string
    {
        return 'Stock';
    }

    public function description(): string
    {
        return 'Stock items and how many are left, such as everything below its minimum.';
    }

    public function isAvailableTo(User $person): bool
    {
        return $person->can('stock.view');
    }

    public function columns(User $person): array
    {
        return ['name' => 'Item', 'sku' => 'SKU', 'on_hand' => 'On hand', 'min_level' => 'Minimum', 'supplier' => 'Supplier'];
    }

    public function defaultColumns(): array
    {
        return ['name', 'on_hand', 'min_level'];
    }

    public function filters(User $person): array
    {
        $warehouses = [];
        foreach (Warehouse::orderBy('name')->get(['id', 'name']) as $warehouse) {
            $warehouses[(string) $warehouse->id] = $warehouse->name;
        }

        return [
            'level' => ['label' => 'Level', 'options' => ['' => 'All items', 'low' => 'Below minimum'], 'default' => 'low'],
            'warehouse' => ['label' => 'Warehouse', 'options' => ['' => 'All warehouses'] + $warehouses, 'default' => ''],
        ];
    }

    protected function query(User $viewer, array $filters): Builder
    {
        $warehouse = ctype_digit($filters['warehouse'] ?? '') ? (int) $filters['warehouse'] : null;

        return StockItem::query()
            ->when(($filters['level'] ?? '') === 'low', fn (Builder $query) => $query->low())
            ->when($warehouse !== null, fn (Builder $query) => $query->whereHas('levels', fn (Builder $levels) => $levels->where('warehouse_id', $warehouse)))
            ->withOnHand($warehouse)
            ->with('supplier')
            ->orderBy('name');
    }

    /**
     * @param  StockItem  $row
     */
    protected function cell(Model $row, string $column): string
    {
        return match ($column) {
            'name' => $row->name,
            'sku' => $row->sku,
            'on_hand' => (int) $row->on_hand.' '.$row->unit,
            'min_level' => $row->min_level > 0 ? (string) $row->min_level : '—',
            'supplier' => $row->supplier?->name ?? '—',
            default => '',
        };
    }

    /**
     * @param  StockItem  $row
     */
    protected function rowUrl(Model $row, User $viewer): ?string
    {
        return route('stock.show', $row);
    }

    protected function listUrl(User $viewer, array $filters): ?string
    {
        return route('stock.index', array_filter(['tab' => ($filters['level'] ?? '') === 'low' ? 'low' : null, 'warehouse' => $filters['warehouse'] ?? null]));
    }
}
