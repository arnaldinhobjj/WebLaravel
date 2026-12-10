<?php

namespace App\Http\Controllers;

use App\Models\CustomerReturn;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Warehouse;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Customer returns: expected, received at goods in, inspected and settled,
 * with resaleable stock items put back on the shelf.
 */
class CustomerReturnController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), CustomerReturn::TABS) ? (string) $request->query('tab') : 'open';
        $open = CustomerReturn::whereIn('status', CustomerReturn::OPEN_STATUSES)->get();

        return view('customer-returns.index', [
            'tab' => $tab,
            'returns' => CustomerReturn::with('stockItem')->inTab($tab)->orderByDesc('id')->paginate(25)->withQueryString(),
            'expected' => $open->where('status', 'expected')->count(),
            'toInspect' => $open->where('status', 'received')->count(),
            'late' => $open->filter->isLate()->count(),
            'refundedThisMonthCents' => (int) CustomerReturn::where('outcome', 'refund')->whereDate('closed_on', '>=', today()->startOfMonth())->sum('refund_cents'),
        ]);
    }

    public function create(): View
    {
        return view('customer-returns.create', ['stockItems' => StockItem::orderBy('name')->get(['id', 'name', 'sku'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer' => ['required', 'string', 'max:120'],
            'order_reference' => ['nullable', 'string', 'max:60'],
            'contact' => ['nullable', 'string', 'max:150'],
            'reason' => ['required', Rule::in(array_keys(CustomerReturn::REASONS))],
            'stock_item_id' => ['nullable', 'integer', Rule::exists(StockItem::class, 'id')],
            'item' => ['required_without:stock_item_id', 'nullable', 'string', 'max:200'],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'details' => ['nullable', 'string', 'max:1000'],
            'already_here' => ['nullable', 'boolean'],
        ], ['item.required_without' => 'Say what’s coming back, or pick the stock item.']);

        $stockItem = filled($data['stock_item_id'] ?? null) ? StockItem::find($data['stock_item_id']) : null;
        $here = (bool) ($data['already_here'] ?? false);
        $return = CustomerReturn::create([
            'customer' => trim($data['customer']),
            'order_reference' => filled($data['order_reference'] ?? null) ? trim($data['order_reference']) : null,
            'contact' => filled($data['contact'] ?? null) ? trim($data['contact']) : null,
            'reason' => $data['reason'],
            'item' => filled($data['item'] ?? null) ? trim($data['item']) : "{$stockItem->name} ({$stockItem->sku})",
            'stock_item_id' => $stockItem?->id,
            'quantity' => (int) $data['quantity'],
            'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
            'status' => $here ? 'received' : 'expected',
            'received_on' => $here ? today() : null,
            'created_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('customer-returns.show', $return)->with('status', "Recorded {$return->number()}.".($here ? ' Inspect it when you can.' : ' Mark it received when it arrives.'));
    }

    public function show(CustomerReturn $return): View
    {
        return view('customer-returns.show', [
            'return' => $return->load(['stockItem', 'restockedWarehouse', 'createdBy', 'inspectedBy']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function receive(Request $request, CustomerReturn $return): RedirectResponse
    {
        abort_unless($return->status === 'expected', 409, 'This return has moved on; reload the page.');
        $data = $request->validateWithBag('receive', [
            'received_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$return->created_at->toDateString()],
        ], ['received_on.before_or_equal' => 'That day hasn’t come yet.', 'received_on.after_or_equal' => 'It can’t arrive before it was expected.']);

        $this->moveOn($return, 'expected', ['status' => 'received', 'received_on' => $data['received_on']]);

        return redirect()->route('customer-returns.show', $return)->with('status', 'Received. Inspect it and settle it with the customer.');
    }

    /**
     * Records what it was like and how it was settled, putting resaleable
     * stock that stays with us (refunded or replaced, not repaired and sent
     * back or refused) back into a warehouse.
     */
    public function settle(Request $request, CustomerReturn $return): RedirectResponse
    {
        abort_unless($return->status === 'received', 409, 'This return has moved on; reload the page.');
        $restocks = fn (Request $request): bool => $return->stock_item_id !== null
            && $request->input('condition') === 'resaleable'
            && in_array($request->input('outcome'), CustomerReturn::OUTCOMES_KEEPING_THE_GOODS, true);
        $data = $request->validateWithBag('settle', [
            'condition' => ['required', Rule::in(array_keys(CustomerReturn::CONDITIONS))],
            'outcome' => ['required', Rule::in(array_keys(CustomerReturn::OUTCOMES))],
            'refund' => ['nullable', 'required_if:outcome,refund', 'regex:/^\d{1,6}(\.\d{1,2})?$/'],
            'warehouse_id' => [Rule::requiredIf($restocks($request)), 'nullable', 'integer', Rule::exists(Warehouse::class, 'id')],
            'closing_note' => ['nullable', 'string', 'max:500', 'required_if:outcome,rejected'],
        ], [
            'refund.required_if' => 'Say how much was refunded.',
            'refund.regex' => 'Give the refund in pounds, e.g. 12 or 12.50.',
            'warehouse_id.required' => 'Pick where it goes back into stock.',
            'closing_note.required_if' => 'Say why the return was refused.',
        ]);

        $restock = $restocks($request);
        $me = CurrentUser::get();
        DB::connection($return->getConnectionName())->transaction(function () use ($return, $data, $restock, $me): void {
            $this->moveOn($return, 'received', [
                'status' => 'closed',
                'condition' => $data['condition'],
                'outcome' => $data['outcome'],
                'refund_cents' => $data['outcome'] === 'refund' ? PurchaseOrder::parseCents($data['refund']) : null,
                'restocked_warehouse_id' => $restock ? (int) $data['warehouse_id'] : null,
                'closing_note' => filled($data['closing_note'] ?? null) ? trim($data['closing_note']) : null,
                'closed_on' => today(),
                'inspected_by_id' => $me->id,
            ]);
            if ($restock) {
                $return->stockItem->record('in', (int) $data['warehouse_id'], $return->quantity, null, "Customer return {$return->number()}", $me);
            }
        });

        return redirect()->route('customer-returns.show', $return)->with('status', 'Settled.'.($restock ? " {$return->quantity} put back into stock." : ''));
    }

    public function cancel(CustomerReturn $return): RedirectResponse
    {
        $this->moveOn($return, 'expected', ['status' => 'cancelled', 'closed_on' => today()]);

        return redirect()->route('customer-returns.show', $return)->with('status', 'Closed as never arrived.');
    }

    /**
     * Moves the return on only if it is still where this request found it.
     *
     * @param  array<string, mixed>  $changes
     */
    private function moveOn(CustomerReturn $return, string $from, array $changes): void
    {
        abort_unless($return->status === $from, 409, 'This return has moved on; reload the page.');
        $changed = CustomerReturn::whereKey($return->id)->where('status', $from)->update([...$changes, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'This return has moved on; reload the page.');
        $return->forceFill($changes)->syncOriginal();
    }
}
