<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\Like;
use App\Support\QrLabels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What is kept in stock, how many are in each warehouse, and every
 * movement in, out, between warehouses and counted.
 */
class StockController extends Controller
{
    public const PER_PAGE = 50;

    /** @var array<string, string> */
    public const TABS = ['all' => 'All items', 'low' => 'Low stock'];

    public function index(Request $request): View|RedirectResponse
    {
        // A scanned code that is exactly one item's SKU opens that item.
        if ($request->boolean('scan') && filled($code = trim((string) $request->string('q')))) {
            $matches = StockItem::whereRaw('lower(sku) = ?', [mb_strtolower($code)])->limit(2)->get(['id']);
            if ($matches->count() === 1) {
                return redirect()->route('stock.show', $matches->first());
            }
        }

        $tab = array_key_exists($chosen = (string) $request->string('tab'), self::TABS) ? $chosen : 'all';
        $filters = $this->filters($request);
        $warehouseId = $filters['warehouse'] === '' ? null : (int) $filters['warehouse'];

        return view('stock.index', [
            'items' => $this->filtered($filters)->when($tab === 'low', fn (Builder $query) => $query->low())
                ->withOnHand($warehouseId)->with('supplier')->orderBy('name')->orderBy('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => ['all' => $this->filtered($filters)->count(), 'low' => $this->filtered($filters)->low()->count()],
            'tab' => $tab,
            'filters' => $filters,
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /**
     * Shelf labels: each item's SKU as a QR code, for scanning at stocktakes,
     * a page of labels at a time.
     */
    public function labels(): View
    {
        return view('stock.labels', ['items' => StockItem::orderBy('name')->orderBy('id')->paginate(QrLabels::PER_PAGE, ['id', 'sku', 'name', 'unit'])->withQueryString()]);
    }

    public function create(): View
    {
        return view('stock.form', $this->formData(new StockItem(['unit' => 'each', 'min_level' => 0, 'reorder_quantity' => 0])));
    }

    public function store(Request $request): RedirectResponse
    {
        $item = StockItem::create($this->validated($request, null));

        return redirect()->route('stock.show', $item)->with('status', "Added {$item->name}. Record goods in to give it stock.");
    }

    public function show(StockItem $item): View
    {
        $me = CurrentUser::get();
        $warehouses = Warehouse::orderBy('name')->get();
        $levels = $item->levels()->pluck('quantity', 'warehouse_id');

        return view('stock.show', [
            'item' => $item->load('supplier'),
            'warehouses' => $warehouses,
            'levels' => $warehouses->mapWithKeys(fn (Warehouse $warehouse): array => [$warehouse->id => (int) ($levels[$warehouse->id] ?? 0)]),
            'batches' => $item->batches()->with('warehouse')->get(),
            'movements' => $item->movements()->with(['warehouse', 'toWarehouse', 'user', 'workOrder:id,title', 'purchaseOrder:id'])->limit(100)->get(),
            'canSeeWorkOrders' => $me->can('work_orders.view'),
            'canSeePurchaseOrders' => $me->can('purchase_orders.view'),
            'canAdjust' => $me->can('stock.adjust'),
            'canReorder' => $me->can('purchase_orders.create') && $item->isLow(),
        ]);
    }

    public function edit(StockItem $item): View
    {
        return view('stock.form', $this->formData($item));
    }

    public function update(Request $request, StockItem $item): RedirectResponse
    {
        $item->update($this->validated($request, $item));

        return redirect()->route('stock.show', $item)->with('status', 'Saved.');
    }

    public function destroy(StockItem $item): RedirectResponse
    {
        if (($onHand = $item->onHand()) !== 0) {
            return back()->with('status', "There are still {$onHand} {$item->unit} of {$item->name} in stock. Take them out or count them to zero first.");
        }

        $item->delete();

        return redirect()->route('stock.index')->with('status', "Removed {$item->name}.");
    }

    /**
     * Goods in, goods out, a move between warehouses or a count.
     */
    public function move(Request $request, StockItem $item): RedirectResponse
    {
        $warehouseIds = Warehouse::pluck('id')->all();
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(StockItem::MOVEMENTS))],
            'warehouse_id' => ['required', 'integer', Rule::in($warehouseIds)],
            'to_warehouse_id' => ['exclude_unless:kind,move', 'required', 'integer', Rule::in($warehouseIds), 'different:warehouse_id'],
            'quantity' => ['required', 'integer', $request->input('kind') === 'count' ? 'min:0' : 'min:1', 'max:1000000'],
            'reason' => [$request->input('kind') === 'out' ? 'required' : 'nullable', 'string', 'max:200'],
        ], [
            'to_warehouse_id.different' => 'Pick a different warehouse to move to.',
            'reason.required' => 'Say what it was taken out for.',
        ]);

        $movement = $item->record($data['kind'], (int) $data['warehouse_id'], (int) $data['quantity'], isset($data['to_warehouse_id']) ? (int) $data['to_warehouse_id'] : null, $data['reason'] ?? null, CurrentUser::get());

        $message = $movement->load(['warehouse', 'toWarehouse'])->summary().'.';
        if ($item->refresh()->isLow()) {
            $message .= " {$item->name} is now below its minimum of {$item->min_level}.";
        }

        return redirect()->route('stock.show', $item)->with('status', $message);
    }

    public function export(Request $request): StreamedResponse
    {
        $warehouses = Warehouse::orderBy('name')->get(['id', 'code']);
        $items = $this->filtered($this->filters($request))->withOnHand()->with(['supplier', 'levels'])->orderBy('name')->get();

        return response()->streamDownload(function () use ($items, $warehouses) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['SKU', 'Item', 'Unit', 'On hand', ...$warehouses->pluck('code')->all(), 'Minimum', 'Low', 'Supplier'], escape: '');
            foreach ($items as $item) {
                $levels = $item->levels->pluck('quantity', 'warehouse_id');
                fputcsv($out, array_map(Csv::safe(...), [
                    $item->sku, $item->name, $item->unit, $item->onHand(),
                    ...$warehouses->map(fn (Warehouse $warehouse): int => (int) ($levels[$warehouse->id] ?? 0))->all(),
                    $item->min_level, $item->isLow() ? 'yes' : 'no', $item->supplier?->name,
                ]), escape: '');
            }
            fclose($out);
        }, 'stock-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{warehouse: string, q: string}
     */
    private function filters(Request $request): array
    {
        $warehouse = (string) $request->string('warehouse');

        return [
            'warehouse' => ctype_digit($warehouse) && Warehouse::whereKey((int) $warehouse)->exists() ? $warehouse : '',
            'q' => trim((string) $request->string('q')),
        ];
    }

    /**
     * Items matching the search; with a warehouse chosen, only those it has
     * held.
     *
     * @param  array{warehouse: string, q: string}  $filters
     * @return Builder<StockItem>
     */
    private function filtered(array $filters): Builder
    {
        return StockItem::query()
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $like = Like::contains(mb_strtolower($filters['q']));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ? escape \'!\'', [$like])->orWhereRaw('lower(sku) like ? escape \'!\'', [$like]));
            })
            ->when($filters['warehouse'] !== '', fn (Builder $query) => $query->whereHas('levels', fn (Builder $levels) => $levels->where('warehouse_id', (int) $filters['warehouse'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(StockItem $item): array
    {
        return [
            'item' => $item,
            'suppliers' => Supplier::where('status', 'approved')->orWhere('id', $item->supplier_id)->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?StockItem $item): array
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique(StockItem::class, 'sku')->ignore($item)],
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
            'min_level' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reorder_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'unit_price' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], ['sku.unique' => 'Another item already has this SKU.']);

        $data['unit_price_cents'] = ($data['unit_price'] ?? '') === '' ? null : PurchaseOrder::parseCents($data['unit_price']);
        unset($data['unit_price']);

        return $data;
    }
}
