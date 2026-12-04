<?php

namespace App\Http\Controllers;

use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The places stock is kept, on one page: add, rename and remove them.
 */
class WarehouseController extends Controller
{
    public function index(): View
    {
        return view('stock.warehouses', [
            'warehouses' => Warehouse::query()
                ->withCount(['levels as items_count' => fn ($query) => $query->where('quantity', '>', 0)])
                ->withSum('levels as units', 'quantity')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $warehouse = Warehouse::create($this->validated($request, null));

        return redirect()->route('stock.warehouses.index')->with('status', "Added {$warehouse->name}.");
    }

    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($this->validated($request, $warehouse));

        return redirect()->route('stock.warehouses.index')->with('status', "Saved {$warehouse->name}.");
    }

    /**
     * Removes a warehouse that never held stock. One with history stays,
     * so the movements still make sense.
     */
    public function destroy(Warehouse $warehouse): RedirectResponse
    {
        $used = StockMovement::where('warehouse_id', $warehouse->id)->orWhere('to_warehouse_id', $warehouse->id)->exists();
        if ($used) {
            return back()->with('status', "{$warehouse->name} has stock history, so it stays on record.");
        }

        $warehouse->delete();

        return redirect()->route('stock.warehouses.index')->with('status', "Removed {$warehouse->name}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Warehouse $warehouse): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validateWithBag($warehouse === null ? 'default' : 'warehouse'.$warehouse->id, [
            'name' => ['required', 'string', 'max:80', Rule::unique(Warehouse::class, 'name')->ignore($warehouse)],
            'code' => ['required', 'string', 'max:12', 'regex:/^[A-Z0-9-]+$/', Rule::unique(Warehouse::class, 'code')->ignore($warehouse)],
            'location' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['code.regex' => 'Use letters, numbers and dashes only.']);
    }
}
