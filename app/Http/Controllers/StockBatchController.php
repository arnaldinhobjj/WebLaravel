<?php

namespace App\Http\Controllers;

use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Batches with lot numbers and expiry dates: booked in with goods, used
 * first-expiry-first as stock goes out, and disposed of when they expire.
 */
class StockBatchController extends Controller
{
    /**
     * Batches that have expired or expire soon, across every item.
     */
    public function expiring(Request $request): View
    {
        $warehouse = $request->filled('warehouse') ? Warehouse::find($request->integer('warehouse')) : null;

        return view('stock.expiring', [
            'batches' => StockBatch::with(['item', 'warehouse'])->expiring()->when($warehouse, fn ($query) => $query->where('warehouse_id', $warehouse->id))->orderBy('expires_on')->orderBy('id')->get(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'warehouse' => $warehouse,
        ]);
    }

    /**
     * Books goods in as a batch with its lot number and expiry date.
     */
    public function store(Request $request, StockItem $item): RedirectResponse
    {
        $data = $request->validateWithBag('batch', [
            'warehouse_id' => ['required', 'integer', Rule::exists(Warehouse::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lot_number' => ['required', 'string', 'max:60'],
            'expires_on' => ['required', 'date', 'after:today'],
        ], ['expires_on.after' => 'That batch has already expired; don’t book it in.']);

        $me = CurrentUser::get();
        $lot = trim($data['lot_number']);
        DB::connection($item->getConnectionName())->transaction(function () use ($item, $data, $lot, $me): void {
            $item->record('in', (int) $data['warehouse_id'], (int) $data['quantity'], null, "Batch {$lot}", $me);
            StockBatch::receive($item->id, (int) $data['warehouse_id'], $lot, $data['expires_on'], (int) $data['quantity'], $me->id);
        });

        return redirect()->route('stock.show', $item)->with('status', "Booked in {$data['quantity']} {$item->unit} from batch {$lot}.");
    }

    /**
     * Takes what's left of a batch out of stock, e.g. because it expired.
     */
    public function dispose(Request $request, StockBatch $batch): RedirectResponse
    {
        $data = $request->validateWithBag('dispose'.$batch->id, ['reason' => ['nullable', 'string', 'max:150']]);
        $item = $batch->item;

        $disposed = DB::connection($batch->getConnectionName())->transaction(function () use ($batch, $item, $data): int {
            // Stock level before batch, as every other stock movement locks them, so the two can't deadlock.
            StockLevel::where('stock_item_id', $batch->stock_item_id)->where('warehouse_id', $batch->warehouse_id)->lockForUpdate()->first();
            $locked = StockBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($locked->quantity === 0) {
                throw ValidationException::withMessages(['reason' => 'Nothing is left of this batch.'])->errorBag('dispose'.$batch->id);
            }
            $quantity = $locked->quantity;
            $locked->update(['quantity' => 0]);
            $reason = filled($data['reason'] ?? null) ? trim($data['reason']) : ($locked->isExpired() ? 'Expired' : 'Disposed of');
            $item->record('out', $locked->warehouse_id, $quantity, null, "{$reason}: batch {$locked->lot_number}", CurrentUser::get(), fromBatches: false);

            return $quantity;
        });

        return redirect()->back()->with('status', "Took {$disposed} {$item->unit} of batch {$batch->lot_number} out of stock.");
    }
}
