<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\Like;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Supplier invoices: logged against a purchase order, checked, approved for
 * payment by someone other than whoever logged them, then paid.
 */
class InvoiceController extends Controller
{
    public const PER_PAGE = 30;

    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Invoice::TABS) ? $chosen : 'approve';
        $filters = $this->filters($request);

        return view('invoices.index', [
            'invoices' => $this->filtered($filters)->inTab($tab)->with(['supplier', 'purchaseOrder'])
                ->orderBy($tab === 'paid' ? 'paid_on' : 'due_on', $tab === 'paid' ? 'desc' : 'asc')->orderBy('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect(Invoice::TABS)->map(fn (string $label, string $key): int => $this->filtered($filters)->inTab($key)->count()),
            'outstanding' => (int) $this->filtered($filters)->unpaid()->sum('amount_cents'),
            'overdue' => (int) $this->filtered($filters)->inTab('overdue')->sum('amount_cents'),
            'tab' => $tab,
            'filters' => $filters,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * The form, filled in from a purchase order when one is given.
     */
    public function create(Request $request): View
    {
        $invoice = new Invoice(['issued_on' => today(), 'due_on' => today()->addDays(30)]);

        if (CurrentUser::get()->can('purchase_orders.view') && ctype_digit($id = (string) $request->string('purchase_order')) && ($order = PurchaseOrder::find((int) $id)) !== null) {
            $invoice->fill(['purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id, 'amount_cents' => $order->total_cents]);
        }

        return view('invoices.form', $this->formData($invoice));
    }

    public function store(Request $request): RedirectResponse
    {
        $invoice = Invoice::create($this->validated($request, null) + ['status' => 'received', 'logged_by_id' => CurrentUser::get()->id]);

        return redirect()->route('invoices.show', $invoice)->with('status', "Invoice {$invoice->number} logged.");
    }

    public function show(Invoice $invoice): View
    {
        $me = CurrentUser::get();

        return view('invoices.show', [
            'invoice' => $invoice->load(['supplier', 'purchaseOrder', 'loggedBy', 'approver']),
            'me' => $me,
            'moves' => array_values(array_filter(array_keys(Invoice::MOVES), fn (string $move): bool => $invoice->allows($move, $me))),
            'problems' => $invoice->matchProblems(),
            'canEdit' => $me->can('invoices.edit') && in_array($invoice->status, ['received', 'disputed'], true),
        ]);
    }

    public function edit(Invoice $invoice): View
    {
        abort_unless(in_array($invoice->status, ['received', 'disputed'], true), 403);

        return view('invoices.form', $this->formData($invoice));
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless(in_array($invoice->status, ['received', 'disputed'], true), 403);
        $invoice->update($this->validated($request, $invoice));

        return redirect()->route('invoices.show', $invoice)->with('status', 'Saved.');
    }

    /**
     * Approves, disputes, settles a dispute or records the payment.
     */
    public function move(Request $request, Invoice $invoice, string $move): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($invoice->allows($move, $me), 403);

        $changes = match ($move) {
            'approve' => ['approved_by_id' => $me->id, 'approved_at' => now()],
            'dispute' => $request->validate(['dispute_reason' => ['required', 'string', 'max:2000']], ['dispute_reason.required' => 'Say what is wrong, for the supplier.'])
                + ['approved_by_id' => null, 'approved_at' => null],
            'pay' => $request->validate([
                'paid_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$invoice->issued_on->toDateString()],
                'payment_reference' => ['nullable', 'string', 'max:60'],
            ]),
            default => [],
        };

        $invoice->update($changes + ['status' => Invoice::MOVES[$move]['to']]);

        return redirect()->route('invoices.show', $invoice)->with('status', match ($move) {
            'approve' => "Invoice {$invoice->number} approved for payment.",
            'dispute' => "Invoice {$invoice->number} disputed.",
            'pay' => "Invoice {$invoice->number} marked paid.",
            default => 'Back to approval.',
        });
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $invoice->delete();

        return redirect()->route('invoices.index')->with('status', "Removed invoice {$invoice->number}.");
    }

    public function export(Request $request): StreamedResponse
    {
        $invoices = $this->filtered($this->filters($request))->with(['supplier', 'approver'])->orderBy('due_on')->get();

        return response()->streamDownload(function () use ($invoices) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Supplier', 'Invoice', 'Purchase order', 'Issued', 'Due', 'Amount', 'Status', 'Approved by', 'Paid on', 'Payment reference'], escape: '');
            foreach ($invoices as $invoice) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $invoice->supplier->name, $invoice->number, $invoice->purchase_order_id, $invoice->issued_on->toDateString(), $invoice->due_on->toDateString(),
                    number_format($invoice->amount_cents / 100, 2, '.', ''), $invoice->statusLabel(), $invoice->approver?->name, $invoice->paid_on?->toDateString(), $invoice->payment_reference,
                ]), escape: '');
            }
            fclose($out);
        }, 'invoices-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{supplier: string, q: string}
     */
    private function filters(Request $request): array
    {
        return [
            'supplier' => ctype_digit($supplier = (string) $request->string('supplier')) ? $supplier : '',
            'q' => trim((string) $request->string('q')),
        ];
    }

    /**
     * @param  array{supplier: string, q: string}  $filters
     * @return Builder<Invoice>
     */
    private function filtered(array $filters): Builder
    {
        return Invoice::query()
            ->when($filters['supplier'] !== '', fn (Builder $query) => $query->where('supplier_id', (int) $filters['supplier']))
            ->when($filters['q'] !== '', fn (Builder $query) => $query->whereRaw('lower(number) like ? escape \'!\'', [Like::contains(mb_strtolower($filters['q']))]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Invoice $invoice): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists(Supplier::class, 'id')],
            'number' => ['required', 'string', 'max:60', Rule::unique(Invoice::class, 'number')->where('supplier_id', (int) $request->input('supplier_id'))->ignore($invoice)],
            'purchase_order_id' => ['nullable', 'integer', Rule::exists(PurchaseOrder::class, 'id'), function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                if (PurchaseOrder::whereKey($value)->value('supplier_id') !== (int) $request->input('supplier_id')) {
                    $fail('That purchase order is for another supplier.');
                }
            }],
            'issued_on' => ['required', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'amount' => ['required', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['number.unique' => 'This supplier already has an invoice with that number.', 'amount.regex' => 'Use an amount such as 1250.00.']);

        if (! CurrentUser::get()->can('purchase_orders.view')) {
            $data['purchase_order_id'] = $invoice?->purchase_order_id;
        }

        return collect($data)->except('amount')->all() + ['amount_cents' => PurchaseOrder::parseCents($data['amount']), 'purchase_order_id' => null];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Invoice $invoice): array
    {
        return [
            'invoice' => $invoice,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'orders' => CurrentUser::get()->can('purchase_orders.view')
                ? PurchaseOrder::with('supplier:id,name')->whereIn('status', ['approved', 'received'])->orWhere('id', $invoice->purchase_order_id)->orderByDesc('id')->get(['id', 'title', 'supplier_id', 'total_cents'])
                : null,
        ];
    }
}
