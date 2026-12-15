<?php

namespace App\Http\Controllers;

use App\Models\StockLevel;
use App\Models\Stocktake;
use App\Models\Warehouse;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Stocktakes: count a whole warehouse, see the differences, then apply them.
 */
class StocktakeController extends Controller
{
    public function index(): View
    {
        return view('stocktakes.index', [
            'stocktakes' => Stocktake::with(['warehouse', 'startedBy', 'finishedBy'])->withCount(['lines as counted_count' => fn ($query) => $query->whereNotNull('counted'), 'lines'])
                ->latest('id')->paginate(30),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['warehouse_id' => ['required', 'integer', Rule::exists(Warehouse::class, 'id')]]);
        $stocktake = Stocktake::start(Warehouse::findOrFail($data['warehouse_id']), CurrentUser::get());

        return redirect()->route('stock.stocktakes.show', $stocktake)->with('status', "Started counting {$stocktake->warehouse->name}.");
    }

    public function show(Stocktake $stocktake): View
    {
        $stocktake->load(['warehouse', 'startedBy', 'finishedBy', 'lines.item']);

        return view('stocktakes.show', [
            'stocktake' => $stocktake,
            'lines' => $stocktake->lines->sortBy(fn ($line): string => mb_strtolower($line->item->name))->values(),
            'currentLevels' => $stocktake->isOpen() ? StockLevel::where('warehouse_id', $stocktake->warehouse_id)->pluck('quantity', 'stock_item_id') : collect(),
        ]);
    }

    /**
     * Saves the counts typed so far; a blank box means not counted yet.
     */
    public function update(Request $request, Stocktake $stocktake): RedirectResponse
    {
        abort_unless($stocktake->isOpen(), 403);
        $data = $request->validate(['counted' => ['array'], 'counted.*' => ['nullable', 'integer', 'min:0', 'max:1000000']], ['counted.*.min' => 'A count can’t be below zero.', 'counted.*.integer' => 'Counts are whole numbers.']);

        foreach ($stocktake->lines as $line) {
            if (array_key_exists($line->id, $data['counted'] ?? [])) {
                $value = $data['counted'][$line->id];
                $line->update(['counted' => $value === null || $value === '' ? null : (int) $value]);
            }
        }

        if ($request->input('then') === 'apply') {
            return $this->apply($stocktake);
        }

        return redirect()->route('stock.stocktakes.show', $stocktake)->with('status', 'Counts saved.');
    }

    public function apply(Stocktake $stocktake): RedirectResponse
    {
        abort_unless($stocktake->isOpen(), 403);
        if (! $stocktake->lines()->whereNotNull('counted')->exists()) {
            throw ValidationException::withMessages(['counted' => 'Count at least one item first.']);
        }

        $changed = $stocktake->apply(CurrentUser::get());

        return redirect()->route('stock.stocktakes.show', $stocktake)
            ->with('status', "Applied. {$changed} ".str('level')->plural($changed).' changed in '.$stocktake->warehouse->name.'.');
    }

    public function cancel(Stocktake $stocktake): RedirectResponse
    {
        abort_unless($stocktake->isOpen(), 403);
        // Not once someone has applied it meanwhile: the stock has changed then.
        $cancelled = Stocktake::whereKey($stocktake->id)->where('status', 'open')
            ->update(['status' => 'cancelled', 'finished_by_id' => CurrentUser::get()->id, 'finished_at' => now(), 'updated_at' => now()]);
        abort_unless($cancelled === 1, 409, 'This stocktake has just been applied; reload the page.');

        return redirect()->route('stock.stocktakes.index')->with('status', "Cancelled the count of {$stocktake->warehouse->name}. Nothing changed.");
    }
}
