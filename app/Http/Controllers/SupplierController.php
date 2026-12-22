<?php

namespace App\Http\Controllers;

use App\Models\DeliveryDiscrepancy;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\SupplierRating;
use App\Models\SupplierReturn;
use App\Support\CurrentUser;
use App\Support\CustomFields;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
            ->withCount([
                'purchaseOrders as open_orders_count' => fn (Builder $query) => $query->open(), 'ratings',
                'certificates as expired_certificates_count' => fn (Builder $query) => $query->expired(),
                'certificates as expiring_certificates_count' => fn (Builder $query) => $query->expiring(),
            ])
            ->withAvg('ratings', 'quality')->withAvg('ratings', 'delivery')->withAvg('ratings', 'price')
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = Like::contains(mb_strtolower($term));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(contact_name) like ? escape \'!\'', [$like])->orWhereRaw('lower(account_number) like ? escape \'!\'', [$like])
                    ->orWhere(fn (Builder $custom) => CustomFields::orWhereValueLike($custom, 'suppliers', $term)));
            })
            ->when($category !== null, fn (Builder $query) => $query->where('category', $category))
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderBy('name')
            ->get();

        return view('suppliers.index', [
            'suppliers' => $suppliers, 'term' => $term, 'category' => $category, 'status' => $status,
            'customColumns' => CustomFields::listColumns('suppliers', $suppliers),
        ]);
    }

    public function create(): View
    {
        return view('suppliers.form', ['supplier' => new Supplier(['status' => 'approved', 'category' => 'parts'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create(Arr::except($request->validate([...$this->rules(), ...CustomFields::rules('suppliers')], [], CustomFields::attributes('suppliers')), 'custom'));
        CustomFields::save('suppliers', $supplier, $request->input('custom', []));

        return redirect()->route('suppliers.show', $supplier)->with('status', "Added {$supplier->name}.");
    }

    public function show(Request $request, Supplier $supplier): View
    {
        $me = CurrentUser::get();
        $canRate = $me->can('suppliers.rate');

        return view('suppliers.show', [
            'supplier' => $supplier,
            'orders' => $me->can('purchase_orders.view')
                ? $supplier->purchaseOrders()->with('requester')->latest('id')->limit(50)->get()
                : null,
            'shipments' => $me->can('shipments.view') ? $supplier->shipments()->limit(20)->get() : null,
            'contracts' => $me->can('contracts.view') ? $supplier->contracts()->orderByDesc('starts_on')->get() : null,
            'discrepancies' => $me->can('discrepancies.view')
                ? $this->openThenRecent(DeliveryDiscrepancy::where('supplier_id', $supplier->id)->orderByDesc('received_on')->orderByDesc('id'), DeliveryDiscrepancy::OPEN_STATUSES)
                : null,
            'returns' => $me->can('supplier_returns.view')
                ? $this->openThenRecent(SupplierReturn::with('lines')->where('supplier_id', $supplier->id)->orderByDesc('id'), SupplierReturn::OPEN_STATUSES)
                : null,
            'certificates' => $supplier->certificates()->get(),
            'scorecard' => $supplier->scorecard(),
            'ratings' => $supplier->ratings()->with(['user', 'purchaseOrder'])->latest('id')->limit(20)->get(),
            'ordersToRate' => $canRate ? $this->ordersToRate($supplier) : null,
            'chosenOrder' => $request->integer('order') ?: null,
        ]);
    }

    /**
     * Every open record, then the latest closed ones, up to ten in all.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $openStatuses
     * @return \Illuminate\Support\Collection<int, TModel>
     */
    private function openThenRecent(Builder $query, array $openStatuses): \Illuminate\Support\Collection
    {
        $open = (clone $query)->whereIn('status', $openStatuses)->get();

        return $open->toBase()->concat((clone $query)->whereNotIn('status', $openStatuses)->limit(max(0, 10 - $open->count()))->get());
    }

    /**
     * Scores the supplier, usually for an order that has arrived. Each order
     * can be rated once.
     */
    public function rate(Request $request, Supplier $supplier): RedirectResponse
    {
        $score = ['required', 'integer', 'between:1,5'];
        $data = $request->validate([
            'purchase_order_id' => ['nullable', 'integer', Rule::in($this->ordersToRate($supplier)->modelKeys())],
            'quality' => $score,
            'delivery' => $score,
            'price' => $score,
            'comment' => ['nullable', 'string', 'max:300'],
        ], ['purchase_order_id.in' => 'That order isn’t one of theirs that has arrived, or it is rated already.']);

        $rating = $supplier->ratings()->create([...$data, 'user_id' => CurrentUser::get()->id]);

        return redirect()->route('suppliers.show', $supplier)->with('status', "Rated {$supplier->name} {$rating->overall()} out of 5.");
    }

    /**
     * Takes back a rating: the person who gave it, or whoever can edit suppliers.
     */
    public function destroyRating(Supplier $supplier, SupplierRating $rating): RedirectResponse
    {
        abort_unless($rating->supplier_id === $supplier->id, 404);
        $me = CurrentUser::get();
        abort_unless($rating->user_id === $me->id || $me->can('suppliers.edit'), 403);

        $rating->delete();

        return back()->with('status', 'Rating removed.');
    }

    /**
     * Orders from this supplier that have arrived and have no rating yet.
     *
     * @return Collection<int, PurchaseOrder>
     */
    private function ordersToRate(Supplier $supplier): Collection
    {
        return $supplier->purchaseOrders()->where('status', 'received')
            ->whereNotIn('id', SupplierRating::query()->whereNotNull('purchase_order_id')->select('purchase_order_id'))
            ->latest('id')->limit(50)->get();
    }

    public function edit(Supplier $supplier): View
    {
        return view('suppliers.form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update(Arr::except($request->validate([...$this->rules($supplier), ...CustomFields::rules('suppliers')], [], CustomFields::attributes('suppliers')), 'custom'));
        CustomFields::save('suppliers', $supplier, $request->input('custom', []));

        return redirect()->route('suppliers.show', $supplier)->with('status', 'Saved.');
    }

    /**
     * Removes a supplier nobody has ordered from. One with orders is kept for
     * the record; block it instead.
     */
    /**
     * Adds a certificate, or renews the one of that kind the supplier already has.
     */
    public function storeCertificate(Request $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(SupplierCertificate::TYPES))],
            'reference' => ['nullable', 'string', 'max:100'],
            'expires_on' => ['required', 'date'],
            'covers_subcontractors' => ['nullable', 'boolean'],
        ]);

        $certificate = $supplier->certificates()->updateOrCreate(['type' => $data['type']], [
            'reference' => $data['reference'] ?? null, 'expires_on' => $data['expires_on'], 'added_by_id' => CurrentUser::get()->id,
            'covers_subcontractors' => $data['type'] === 'public_liability' && (bool) ($data['covers_subcontractors'] ?? false),
        ]);

        return redirect()->to(route('suppliers.show', $supplier).'#certificates')
            ->with('status', ($certificate->wasRecentlyCreated ? 'Added ' : 'Renewed ').$certificate->typeLabel().'.');
    }

    public function destroyCertificate(Supplier $supplier, SupplierCertificate $certificate): RedirectResponse
    {
        abort_unless($certificate->supplier_id === $supplier->id, 404);
        $certificate->delete();

        return redirect()->to(route('suppliers.show', $supplier).'#certificates')->with('status', "Removed {$certificate->typeLabel()}.");
    }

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
