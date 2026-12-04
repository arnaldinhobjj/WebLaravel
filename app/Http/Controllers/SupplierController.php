<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The companies Fort Vale buys from: who to call, the account number, and
 * whether they may still be ordered from.
 */
class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim((string) $request->string('q'));
        $category = array_key_exists($chosen = (string) $request->string('category'), Supplier::CATEGORIES) ? $chosen : null;
        $status = array_key_exists($chosen = (string) $request->string('status'), Supplier::STATUSES) ? $chosen : null;

        $suppliers = Supplier::query()
            ->withCount(['purchaseOrders as open_orders_count' => fn (Builder $query) => $query->open()])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.mb_strtolower($term).'%';
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ?', [$like])
                    ->orWhereRaw('lower(contact_name) like ?', [$like])->orWhereRaw('lower(account_number) like ?', [$like]));
            })
            ->when($category !== null, fn (Builder $query) => $query->where('category', $category))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderBy('name')
            ->get();

        return view('suppliers.index', ['suppliers' => $suppliers, 'term' => $term, 'category' => $category, 'status' => $status]);
    }

    public function create(): View
    {
        return view('suppliers.form', ['supplier' => new Supplier(['status' => 'approved', 'category' => 'parts'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($request->validate($this->rules()));

        return redirect()->route('suppliers.show', $supplier)->with('status', "Added {$supplier->name}.");
    }

    public function show(Supplier $supplier): View
    {
        $me = CurrentUser::get();

        return view('suppliers.show', [
            'supplier' => $supplier,
            'orders' => $me->can('purchase_orders.view')
                ? $supplier->purchaseOrders()->with('requester')->latest('id')->limit(50)->get()
                : null,
            'shipments' => $me->can('shipments.view') ? $supplier->shipments()->limit(20)->get() : null,
            'contracts' => $me->can('contracts.view') ? $supplier->contracts()->orderByDesc('starts_on')->get() : null,
        ]);
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validate($this->rules($supplier)));

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Saved.');
    }

    /**
     * Removes a supplier nobody has ordered from. One with orders is kept for
     * the record; block it instead.
     */
    public function destroy(Supplier $supplier): RedirectResponse
    {
        $orders = $supplier->purchaseOrders()->count();
        if ($orders > 0) {
            return back()->with('status', "{$supplier->name} has {$orders} purchase ".str('order')->plural($orders).', so it stays on record. Block it instead.');
        }

        $supplier->delete();

        return redirect()->route('suppliers.index')->with('status', "Removed {$supplier->name}.");
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(?Supplier $supplier = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique(Supplier::class, 'name')->ignore($supplier)],
            'category' => ['required', Rule::in(array_keys(Supplier::CATEGORIES))],
            'status' => ['required', Rule::in(array_keys(Supplier::STATUSES))],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
