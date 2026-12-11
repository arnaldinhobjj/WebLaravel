<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Reorder suggestions: everything below its minimum, less what's already
 * on an open purchase order, grouped by who it's bought from, ready to
 * raise as one draft order per supplier.
 */
class ReorderController extends Controller
{
    public function index(): View
    {
        $items = StockItem::with('supplier')->withOnHand()->low()->orderBy('name')->get();
        $onOrder = self::onOrder($items->pluck('id')->all());

        $rows = $items->map(fn (StockItem $item): array => [
            'item' => $item,
            'on_hand' => $item->onHand(),
            'on_order' => $onOrder[$item->id] ?? 0,
            'suggested' => self::suggested($item, $onOrder[$item->id] ?? 0),
        ]);
        [$toOrder, $covered] = $rows->partition(fn (array $row): bool => $row['suggested'] > 0);

        return view('stock.reorder', [
            'groups' => $toOrder->groupBy(fn (array $row): string => (string) ($row['item']->supplier_id ?? ''))
                ->sortBy(fn (Collection $rows, string $supplierId): string => $supplierId === '' ? "\u{FFFF}" : mb_strtolower($rows->first()['item']->supplier->name))
                ->map(fn (Collection $rows): array => [
                    'supplier' => $rows->first()['item']->supplier,
                    'rows' => $rows->values(),
                    'value_cents' => (int) $rows->sum(fn (array $row): int => $row['suggested'] * (int) $row['item']->unit_price_cents),
                ]),
            'covered' => $covered->values(),
        ]);
    }

    /**
     * Raises a draft purchase order to one supplier for the items ticked.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists(Supplier::class, 'id')],
            'items' => ['required', 'array'],
            'items.*.include' => ['nullable', 'boolean'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $bag = 'supplier'.$data['supplier_id'];

        $quantities = collect($data['items'])->filter(fn (array $item): bool => (bool) ($item['include'] ?? false))->map(fn (array $item): ?int => isset($item['quantity']) ? (int) $item['quantity'] : null);
        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Tick at least one item to order.'])->errorBag($bag);
        }
        if ($quantities->contains(null)) {
            throw ValidationException::withMessages(['items' => 'Say how many of each ticked item to order.'])->errorBag($bag);
        }
        if ($quantities->count() > PurchaseOrder::MAX_LINES) {
            throw ValidationException::withMessages(['items' => 'Tick up to '.PurchaseOrder::MAX_LINES.' items for one order; order the rest on a second one.'])->errorBag($bag);
        }

        $supplier = Supplier::findOrFail($data['supplier_id']);
        if (! $supplier->canBeOrderedFrom()) {
            throw ValidationException::withMessages(['items' => "{$supplier->name} is ".mb_strtolower(Supplier::STATUSES[$supplier->status] ?? $supplier->status).', so nothing can be ordered from them.'])->errorBag($bag);
        }

        $items = StockItem::whereKey($quantities->keys()->map(fn ($id): int => (int) $id)->all())->where('supplier_id', $supplier->id)->orderBy('name')->get();
        abort_unless($items->count() === $quantities->count(), 422, 'Those items aren’t all bought from this supplier.');

        $me = CurrentUser::get();
        $order = DB::connection((new PurchaseOrder)->getConnectionName())->transaction(function () use ($items, $quantities, $supplier, $me): PurchaseOrder {
            $order = PurchaseOrder::create([
                'title' => $items->count() === 1 ? "Restock: {$items->first()->name}" : "Restock: {$items->count()} items",
                'supplier_id' => $supplier->id,
                'requested_by_id' => $me->id,
                'status' => 'draft',
            ]);
            $order->replaceLines($items->map(fn (StockItem $item): array => [
                'description' => "{$item->name} ({$item->sku})",
                'stock_item_id' => $item->id,
                'quantity' => $quantities[$item->id],
                'unit_price_cents' => (int) $item->unit_price_cents,
            ])->all());
            $order->notes()->create(['user_id' => $me->id, 'change' => 'created it from the reorder suggestions']);

            return $order;
        });

        return redirect()->route('purchase-orders.show', $order)->with('status', "Purchase order #{$order->id} saved as a draft with {$items->count()} ".str('item')->plural($items->count()).'. Check the prices and submit it.');
    }

    /**
     * Still to arrive on open orders (drafts included, so a draft isn't
     * suggested twice), by stock item.
     *
     * @param  list<int>  $itemIds
     * @return array<int, int>
     */
    public static function onOrder(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return PurchaseOrderLine::whereIn('stock_item_id', $itemIds)
            ->whereHas('purchaseOrder', fn ($query) => $query->open())
            ->get(['stock_item_id', 'quantity', 'received_quantity'])
            ->groupBy('stock_item_id')
            ->map(fn (Collection $lines): int => (int) $lines->sum(fn (PurchaseOrderLine $line): int => $line->outstanding()))
            ->all();
    }

    /**
     * How many to order once what's on order has arrived: none if that's
     * enough, otherwise the reorder quantity or at least the shortfall.
     */
    public static function suggested(StockItem $item, int $onOrder): int
    {
        $shortfall = $item->min_level - $item->onHand() - $onOrder;

        return $shortfall > 0 ? max($item->reorder_quantity, $shortfall) : 0;
    }
}
