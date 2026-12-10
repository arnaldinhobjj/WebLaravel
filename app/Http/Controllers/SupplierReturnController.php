<?php

namespace App\Http\Controllers;

use App\Models\DeliveryDiscrepancy;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\SupplierReturn;
use App\Models\Warehouse;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Returns to supplier: asking for a return authorisation, sending the
 * goods back (booking stock items out of the warehouse they leave from)
 * and recording the credit.
 */
class SupplierReturnController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab');
        $tab = array_key_exists($tab, SupplierReturn::TABS) ? $tab : 'open';
        $supplier = CurrentUser::get()->hasPermission('suppliers.view') ? Supplier::find($request->integer('supplier') ?: null) : null;
        $onlySupplier = fn (Builder $query, Supplier $supplier): Builder => $query->where('supplier_id', $supplier->id);
        $open = SupplierReturn::open()->when($supplier, $onlySupplier)->get(['id', 'status', 'authorised_on', 'sent_on']);

        return view('supplier-returns.index', [
            'returns' => SupplierReturn::with(['supplier', 'lines'])->inTab($tab)->when($supplier, $onlySupplier)
                ->orderByDesc('id')->paginate(25)->withQueryString(),
            'tab' => $tab,
            'supplier' => $supplier,
            'counts' => $open->countBy('status'),
            'late' => $open->filter->isLate()->count(),
            'creditedThisYearCents' => (int) SupplierReturn::query()->where('status', 'credited')->whereYear('closed_on', today()->year)->when($supplier, $onlySupplier)->sum('credit_cents'),
        ]);
    }

    public function create(Request $request): View
    {
        $discrepancy = DeliveryDiscrepancy::find((int) $request->query('discrepancy'));
        $reason = match ($discrepancy?->kind) {
            'damaged' => 'damaged',
            'wrong', 'over' => 'wrong',
            default => 'faulty',
        };

        return view('supplier-returns.create', [
            'return' => new SupplierReturn(['supplier_id' => $discrepancy?->supplier_id, 'delivery_discrepancy_id' => $discrepancy?->id, 'reason' => $reason]),
            'lines' => old('lines', $discrepancy ? [['description' => $discrepancy->item, 'quantity' => $discrepancy->kind === 'over' && $discrepancy->quantity_received > $discrepancy->quantity_expected ? $discrepancy->quantity_received - $discrepancy->quantity_expected : $discrepancy->quantity_received]] : []),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'discrepancies' => DeliveryDiscrepancy::open()->with('supplier')->orderByDesc('received_on')->get(['id', 'item', 'supplier_id', 'received_on']),
            'stockItems' => StockItem::orderBy('name')->get(['id', 'name', 'sku']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists(Supplier::class, 'id')],
            'delivery_discrepancy_id' => ['nullable', 'integer', Rule::exists(DeliveryDiscrepancy::class, 'id')],
            'reason' => ['required', Rule::in(array_keys(SupplierReturn::REASONS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'max:'.SupplierReturn::MAX_LINES],
            'lines.*.description' => ['nullable', 'string', 'max:150'],
            'lines.*.stock_item_id' => ['nullable', 'integer', Rule::exists(StockItem::class, 'id')],
            'lines.*.quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_price' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'lines.*.unit_price.regex' => 'Give the price in pounds, e.g. 4.50.',
        ]);

        $items = StockItem::whereIn('id', collect($data['lines'])->pluck('stock_item_id')->filter()->all())->get()->keyBy('id');
        $lines = [];
        foreach ($data['lines'] as $i => $line) {
            $description = trim((string) ($line['description'] ?? '')) ?: $items->get((int) ($line['stock_item_id'] ?? 0))?->name;
            if ($description === null) {
                continue;
            }
            if (empty($line['quantity'])) {
                throw ValidationException::withMessages(["lines.$i.quantity" => 'How many?']);
            }
            $lines[] = [
                'description' => $description,
                'stock_item_id' => $line['stock_item_id'] ?? null,
                'quantity' => (int) $line['quantity'],
                'unit_cents' => filled($line['unit_price'] ?? null) ? PurchaseOrder::parseCents($line['unit_price']) : null,
            ];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item to send back.']);
        }

        $return = DB::connection((new SupplierReturn)->getConnectionName())->transaction(function () use ($data, $lines): SupplierReturn {
            $return = SupplierReturn::create([
                'supplier_id' => $data['supplier_id'],
                'delivery_discrepancy_id' => $data['delivery_discrepancy_id'] ?? null,
                'reason' => $data['reason'],
                'status' => 'requested',
                'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                'created_by_id' => CurrentUser::get()->id,
            ]);
            $return->lines()->createMany($lines);

            return $return;
        });

        return redirect()->route('supplier-returns.show', $return)->with('status', "{$return->number()} started. Ask {$return->supplier->name} for a return authorisation.");
    }

    public function show(SupplierReturn $supplierReturn): View
    {
        $supplierReturn->load(['supplier', 'discrepancy', 'warehouse', 'createdBy', 'lines.stockItem']);

        return view('supplier-returns.show', [
            'return' => $supplierReturn,
            'warehouses' => $supplierReturn->lines->contains(fn ($line): bool => $line->stock_item_id !== null) ? Warehouse::orderBy('name')->get(['id', 'name', 'code']) : collect(),
        ]);
    }

    /**
     * The supplier gave a return authorisation (RMA) number.
     */
    public function authorise(Request $request, SupplierReturn $supplierReturn): RedirectResponse
    {
        abort_unless($supplierReturn->status === 'requested', 409, 'This return has already been authorised.');
        $data = $request->validateWithBag('authorise', [
            'rma_reference' => ['required', 'string', 'max:60'],
        ], ['rma_reference.required' => 'Give the supplier’s return number.']);

        $authorised = SupplierReturn::whereKey($supplierReturn->id)->where('status', 'requested')
            ->update(['status' => 'authorised', 'rma_reference' => trim($data['rma_reference']), 'authorised_on' => today(), 'updated_at' => now()]);
        abort_unless($authorised === 1, 409, 'This return has already been authorised.');

        return redirect()->route('supplier-returns.show', $supplierReturn)->with('status', 'Authorised. Send it back within '.SupplierReturn::SEND_WITHIN_DAYS.' days.');
    }

    /**
     * The goods went back; stock items leave the warehouse they're sent from.
     */
    public function send(Request $request, SupplierReturn $supplierReturn): RedirectResponse
    {
        abort_unless($supplierReturn->status === 'authorised', 409, 'Only an authorised return can be sent.');
        $hasStock = $supplierReturn->lines()->whereNotNull('stock_item_id')->exists();
        $data = $request->validateWithBag('send', [
            'sent_on' => ['required', 'date', 'before_or_equal:today'],
            'carrier' => ['nullable', 'string', 'max:80'],
            'tracking_number' => ['nullable', 'string', 'max:80'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists(Warehouse::class, 'id'), Rule::requiredIf($hasStock)],
        ], ['warehouse_id.required' => 'Say which store the stock items leave from.']);

        try {
            DB::connection($supplierReturn->getConnectionName())->transaction(function () use ($supplierReturn, $data): void {
                $moved = SupplierReturn::whereKey($supplierReturn->id)->where('status', 'authorised')->update([
                    'status' => 'sent', 'sent_on' => $data['sent_on'], 'warehouse_id' => $data['warehouse_id'] ?? null,
                    'carrier' => filled($data['carrier'] ?? null) ? trim($data['carrier']) : null,
                    'tracking_number' => filled($data['tracking_number'] ?? null) ? trim($data['tracking_number']) : null,
                    'updated_at' => now(),
                ]);
                abort_unless($moved === 1, 409, 'This return was sent already.');

                foreach ($supplierReturn->lines()->with('stockItem')->whereNotNull('stock_item_id')->get() as $line) {
                    $line->stockItem?->record('out', (int) $data['warehouse_id'], $line->quantity, null, "Returned to supplier ({$supplierReturn->number()})", CurrentUser::get());
                }
            });
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['warehouse_id' => $exception->errors()['quantity'] ?? $exception->getMessage()])->errorBag('send');
        }

        return redirect()->route('supplier-returns.show', $supplierReturn)->with('status', 'Sent. It’s waiting for the credit now.');
    }

    /**
     * The supplier credited it, or it closed without a credit (replaced or refused).
     */
    public function close(Request $request, SupplierReturn $supplierReturn): RedirectResponse
    {
        abort_unless($supplierReturn->isOpen(), 409, 'This return is already closed.');
        $data = $request->validateWithBag('close', [
            'outcome' => ['required', Rule::in(['credited', 'closed'])],
            'credit' => ['nullable', 'required_if:outcome,credited', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:300', 'required_if:outcome,closed'],
        ], [
            'credit.required_if' => 'Say how much the credit note is for.',
            'credit.regex' => 'Give the credit in pounds, e.g. 45 or 45.50.',
            'note.required_if' => 'Say why there’s no credit, e.g. replaced instead.',
        ]);

        $credited = $data['outcome'] === 'credited';
        $closed = SupplierReturn::whereKey($supplierReturn->id)->whereIn('status', SupplierReturn::OPEN_STATUSES)->update([
            'status' => $data['outcome'],
            'credit_cents' => $credited ? PurchaseOrder::parseCents($data['credit']) : null,
            'closed_on' => today(),
            'notes' => Str::limit(trim(implode("\n", array_filter([$supplierReturn->notes, $data['note'] ?? null]))), 1000, '') ?: null,
            'updated_at' => now(),
        ]);
        abort_unless($closed === 1, 409, 'This return is already closed.');

        return redirect()->route('supplier-returns.show', $supplierReturn)->with('status', $credited ? 'Credit recorded.' : 'Closed.');
    }
}
