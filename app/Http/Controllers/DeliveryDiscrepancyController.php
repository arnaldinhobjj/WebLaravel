<?php

namespace App\Http\Controllers;

use App\Models\DeliveryDiscrepancy;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Delivery discrepancies: goods that arrived short, over, damaged or
 * wrong, raised with the supplier and put right by a credit, a
 * replacement or a return.
 */
class DeliveryDiscrepancyController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab');
        $tab = array_key_exists($tab, DeliveryDiscrepancy::TABS) ? $tab : 'open';
        $suppliers = Supplier::orderBy('name')->get(['id', 'name']);
        $supplier = $suppliers->firstWhere('id', (int) $request->query('supplier'));
        $onlySupplier = fn (Builder $query, Supplier $supplier): Builder => $query->where('supplier_id', $supplier->id);
        $open = DeliveryDiscrepancy::open()->when($supplier, $onlySupplier)->get(['id', 'status', 'raised_on', 'value_cents']);

        return view('discrepancies.index', [
            'discrepancies' => DeliveryDiscrepancy::with(['supplier', 'purchaseOrder'])->inTab($tab)->when($supplier, $onlySupplier)
                ->orderByDesc('received_on')->orderByDesc('id')->paginate(25)->withQueryString(),
            'tab' => $tab,
            'suppliers' => $suppliers,
            'supplier' => $supplier,
            'openCount' => $open->count(),
            'atStakeCents' => (int) $open->sum('value_cents'),
            'toChase' => $open->filter->needsChasing()->count(),
            'creditedThisYearCents' => (int) DeliveryDiscrepancy::query()->where('outcome', 'credit')->whereYear('resolved_on', today()->year)->when($supplier, $onlySupplier)->sum('credit_cents'),
        ]);
    }

    public function create(Request $request): View
    {
        $order = PurchaseOrder::find((int) $request->query('order'));

        return view('discrepancies.form', [
            'discrepancy' => new DeliveryDiscrepancy(['received_on' => today(), 'status' => 'open', 'purchase_order_id' => $order?->id, 'supplier_id' => $order?->supplier_id]),
            ...$this->choices(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $discrepancy = DeliveryDiscrepancy::create([...$this->validated($request, null), 'recorded_by_id' => $me->id]);

        // Whoever ordered the goods hears they didn't arrive as ordered.
        $requester = $discrepancy->purchaseOrder?->requester;
        if ($requester !== null && $requester->id !== $me->id) {
            $requester->notify(new DueDateReminder(
                "Delivery problem on {$discrepancy->purchaseOrder->title}",
                DeliveryDiscrepancy::KINDS[$discrepancy->kind].": {$discrepancy->item}".($discrepancy->quantities() ? " ({$discrepancy->quantities()})" : '').'.',
                route('discrepancies.index', ['tab' => 'open'], false),
            ));
        }

        return redirect()->route('discrepancies.index')->with('status', "Recorded: {$discrepancy->item}.");
    }

    public function edit(DeliveryDiscrepancy $discrepancy): View
    {
        return view('discrepancies.form', ['discrepancy' => $discrepancy, ...$this->choices()]);
    }

    public function update(Request $request, DeliveryDiscrepancy $discrepancy): RedirectResponse
    {
        $discrepancy->update($this->validated($request, $discrepancy));

        return redirect()->route('discrepancies.index', ['tab' => $discrepancy->isOpen() ? 'open' : 'closed'])->with('status', 'Saved.');
    }

    /**
     * @return array{suppliers: mixed, orders: mixed}
     */
    private function choices(): array
    {
        return [
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'orders' => PurchaseOrder::with('supplier')->whereIn('status', ['approved', 'received'])->orderByDesc('id')->limit(100)->get(['id', 'title', 'supplier_id', 'status']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?DeliveryDiscrepancy $current): array
    {
        $money = ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'];
        $data = $request->validate([
            'purchase_order_id' => ['nullable', 'integer', Rule::exists(PurchaseOrder::class, 'id')],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id'), 'required_without:purchase_order_id'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'kind' => ['required', Rule::in(array_keys(DeliveryDiscrepancy::KINDS))],
            'item' => ['required', 'string', 'max:150'],
            'quantity_expected' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'quantity_received' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'value' => $money,
            'details' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::in(array_keys(DeliveryDiscrepancy::STATUSES))],
            'raised_on' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:received_on'],
            'supplier_reference' => ['nullable', 'string', 'max:60'],
            'outcome' => ['nullable', Rule::in(array_keys(DeliveryDiscrepancy::OUTCOMES)), 'required_if:status,resolved'],
            'credit' => [...$money, Rule::requiredIf(fn (): bool => $request->input('status') === 'resolved' && $request->input('outcome') === 'credit')],
        ], [
            'supplier_id.required_without' => 'Pick the supplier, or the purchase order it was for.',
            'received_on.before_or_equal' => 'It can’t have arrived in the future.',
            'raised_on.after_or_equal' => 'It can’t be raised before it arrived.',
            'value.regex' => 'Give the value in pounds, e.g. 45 or 45.50.',
            'credit.regex' => 'Give the credit in pounds, e.g. 45 or 45.50.',
            'outcome.required_if' => 'Say how it was put right.',
            'credit.required' => 'Say how much the credit note is for.',
        ]);
        $order = isset($data['purchase_order_id']) ? PurchaseOrder::find($data['purchase_order_id']) : null;
        $closed = ! in_array($data['status'], DeliveryDiscrepancy::OPEN_STATUSES, true);
        $resolved = $data['status'] === 'resolved';

        return [
            'purchase_order_id' => $order?->id,
            'supplier_id' => $order?->supplier_id ?? $data['supplier_id'] ?? null,
            'received_on' => $data['received_on'],
            'kind' => $data['kind'],
            'item' => trim($data['item']),
            'quantity_expected' => $data['quantity_expected'] ?? null,
            'quantity_received' => $data['quantity_received'] ?? null,
            'value_cents' => filled($data['value'] ?? null) ? PurchaseOrder::parseCents($data['value']) : null,
            'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
            'status' => $data['status'],
            // Raised today unless a date is given; kept once set.
            'raised_on' => $data['raised_on'] ?? $current?->raised_on?->toDateString() ?? ($data['status'] === 'open' ? null : today()->toDateString()),
            'supplier_reference' => filled($data['supplier_reference'] ?? null) ? trim($data['supplier_reference']) : null,
            'outcome' => $resolved ? $data['outcome'] : null,
            'credit_cents' => $resolved && $data['outcome'] === 'credit' ? PurchaseOrder::parseCents($data['credit']) : null,
            'resolved_on' => $closed ? ($current?->resolved_on?->toDateString() ?? today()->toDateString()) : null,
        ];
    }
}
