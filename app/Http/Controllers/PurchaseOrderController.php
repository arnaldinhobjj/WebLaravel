<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\EmailTemplate;
use App\Models\InterestDeclaration;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WorkOrder;
use App\Services\Email\Mailer;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\Like;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Purchase orders: whoever may create them asks for things from a supplier,
 * someone with the approve permission (never the requester) decides, and the
 * requester marks the order received when it arrives.
 */
class PurchaseOrderController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tabs = $me->can('purchase_orders.approve') ? PurchaseOrder::TABS : array_diff_key(PurchaseOrder::TABS, ['approve' => true]);
        $tab = array_key_exists($chosen = (string) $request->string('tab'), $tabs) ? $chosen : 'open';
        $filters = $this->filters($request);

        return view('purchase-orders.index', [
            'orders' => $this->filtered($filters)->inTab($tab, $me)->with(['supplier', 'requester'])->latest('id')->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect($tabs)->map(fn (string $label, string $key): int => $this->filtered($filters)->inTab($key, $me)->count()),
            'openValue' => (int) $this->filtered($filters)->open()->sum('total_cents'),
            'tabs' => $tabs,
            'tab' => $tab,
            'filters' => $filters,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * The form, filled in with a supplier or a work order when one is given.
     */
    public function create(Request $request): View
    {
        $order = new PurchaseOrder([
            'supplier_id' => ctype_digit($supplier = (string) $request->string('supplier')) ? (int) $supplier : null,
        ]);

        if (CurrentUser::get()->can('work_orders.view') && ctype_digit($id = (string) $request->string('work_order')) && ($workOrder = WorkOrder::find((int) $id)) !== null) {
            $order->fill(['work_order_id' => $workOrder->id, 'title' => "Parts for: {$workOrder->title}"]);
        }

        $prefillLines = [];
        if (CurrentUser::get()->can('stock.view') && ctype_digit($id = (string) $request->string('stock_item')) && ($item = StockItem::with('supplier')->find((int) $id)) !== null) {
            $order->fill(['title' => "Restock: {$item->name}", 'supplier_id' => $item->supplier?->canBeOrderedFrom() ? $item->supplier_id : $order->supplier_id]);
            $prefillLines[] = [
                'description' => "{$item->name} ({$item->sku})",
                'stock_item_id' => $item->id,
                'quantity' => $item->suggestedOrderQuantity(),
                'unit_price' => $item->unit_price_cents === null ? '' : number_format($item->unit_price_cents / 100, 2, '.', ''),
            ];
        }

        return view('purchase-orders.form', $this->formData($order) + ['prefillLines' => $prefillLines]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        [$data, $lines] = $this->validated($request, null);

        $order = PurchaseOrder::create($data + ['requested_by_id' => $me->id, 'status' => 'draft']);
        $order->replaceLines($lines);
        $order->notes()->create(['user_id' => $me->id, 'change' => 'created it']);

        return redirect()->route('purchase-orders.show', $order)->with('status', "Purchase order #{$order->id} saved as a draft. Submit it when it’s ready.");
    }

    public function show(PurchaseOrder $order): View
    {
        $me = CurrentUser::get();

        $order->load(['supplier', 'requester', 'decider', 'workOrder', 'lines.stockItem', 'notes.user', 'shipments', 'invoices', 'rating']);
        $canReceive = $order->allows('receive', $me);

        return view('purchase-orders.show', [
            'order' => $order,
            'interest' => in_array($order->status, ['draft', 'submitted', 'approved'], true) ? InterestDeclaration::heldBy($me, $order->supplier_id) : null,
            'budgetCheck' => $order->status === 'submitted' && ($me->can('purchase_orders.approve') || $me->can('budgets.view')) ? Budget::checkFor($order) : null,
            'me' => $me,
            'moves' => array_values(array_filter(array_keys(PurchaseOrder::MOVES), fn (string $move): bool => $move !== 'receive' && $order->allows($move, $me))),
            'canReceive' => $canReceive,
            'warehouses' => $canReceive && $order->lines->contains(fn ($line): bool => $line->stock_item_id !== null) ? Warehouse::orderBy('name')->get(['id', 'name', 'code']) : null,
            'canChange' => $order->canBeChangedBy($me),
            'canNote' => $this->canNote($order, $me),
        ]);
    }

    public function edit(PurchaseOrder $order): View
    {
        abort_unless($order->canBeChangedBy(CurrentUser::get()), 403);

        return view('purchase-orders.form', $this->formData($order->load('lines')));
    }

    public function update(Request $request, PurchaseOrder $order): RedirectResponse
    {
        abort_unless($order->canBeChangedBy(CurrentUser::get()), 403);
        [$data, $lines] = $this->validated($request, $order);

        $order->update($data);
        $order->replaceLines($lines);

        return redirect()->route('purchase-orders.show', $order)->with('status', 'Saved.');
    }

    /**
     * Submits, approves, rejects, receives, cancels or reopens the order.
     */
    public function move(Request $request, PurchaseOrder $order, string $move, Mailer $mailer): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($order->allows($move, $me), 403);

        $data = $request->validate([
            'note' => [$move === 'reject' ? 'required' : 'nullable', 'string', 'max:2000'],
        ], ['note.required' => 'Say why it is rejected, so the requester can fix it.']);

        if (in_array($move, ['submit', 'approve'], true) && ! $order->supplier->canBeOrderedFrom()) {
            throw ValidationException::withMessages(['note' => "{$order->supplier->name} is {$order->supplier->statusLabel()}, so it can’t be ordered from. Choose another supplier."]);
        }
        if ($move === 'receive' && $order->hasStockToBookIn()) {
            throw ValidationException::withMessages(['note' => 'Book the stock in with “Book in what arrived”, so it reaches the warehouse.']);
        }
        if ($move === 'submit' && $order->lines()->doesntExist()) {
            throw ValidationException::withMessages(['note' => 'Add at least one line before submitting.']);
        }

        abort_unless($order->move($move, $me, $data['note'] ?? null), 409, 'Someone else has just changed this order; reload the page.');

        if (in_array($move, ['approve', 'reject'], true)) {
            $this->tellRequester($order, $me, $data['note'] ?? null, $mailer);
        }

        return redirect()->route('purchase-orders.show', $order)->with('status', match ($move) {
            'submit' => 'Submitted for approval.',
            'approve' => "Approved purchase order #{$order->id}.",
            'reject' => "Rejected purchase order #{$order->id}.",
            'receive' => 'Marked as received.',
            'cancel' => 'Cancelled.',
            default => 'Back to draft. You can change it now.',
        });
    }

    /**
     * Books in what arrived, line by line, into a warehouse for stock items.
     * The order is received once every line is complete.
     */
    public function receive(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($order->allows('receive', $me), 403);

        $lines = $order->lines()->get()->keyBy('id');
        $data = $request->validate([
            'received' => ['required', 'array'],
            'received.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists(Warehouse::class, 'id')],
        ]);

        $quantities = collect($data['received'])->only($lines->keys()->all())->map(fn (mixed $quantity): int => (int) $quantity)->filter();
        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages(['received' => 'Fill in how many arrived.']);
        }
        foreach ($quantities as $id => $quantity) {
            if ($quantity > $lines[$id]->outstanding()) {
                throw ValidationException::withMessages(["received.$id" => "Only {$lines[$id]->outstanding()} still to come."]);
            }
        }
        if (empty($data['warehouse_id']) && $quantities->keys()->contains(fn (int $id): bool => $lines[$id]->stock_item_id !== null)) {
            throw ValidationException::withMessages(['warehouse_id' => 'Choose the warehouse the stock goes into.']);
        }

        $units = $order->receiveGoods($quantities->all(), isset($data['warehouse_id']) ? Warehouse::find($data['warehouse_id']) : null, $me);

        return redirect()->route('purchase-orders.show', $order)->with('status', $order->fresh()->status === 'received'
            ? "Booked in {$units}. Everything has arrived, so the order is received."
            : "Booked in {$units}. The rest is still to come.");
    }

    public function storeNote(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($this->canNote($order, $me), 403);

        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $order->notes()->create(['user_id' => $me->id, 'body' => $data['body']]);
        $order->touch();

        return redirect()->to(route('purchase-orders.show', $order).'#timeline')->with('status', 'Note added.');
    }

    public function destroy(PurchaseOrder $order): RedirectResponse
    {
        $order->delete();

        return redirect()->route('purchase-orders.index')->with('status', "Removed purchase order #{$order->id}.");
    }

    /**
     * The orders in the current tab and filters, one row each.
     */
    public function export(Request $request): StreamedResponse
    {
        $orders = $this->filtered($this->filters($request))->with(['supplier', 'requester', 'decider'])->latest('id')->get();

        return response()->streamDownload(function () use ($orders) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Number', 'Title', 'Supplier', 'Status', 'Requested by', 'Needed by', 'Total', 'Submitted', 'Decided by', 'Decided', 'Received'], escape: '');
            foreach ($orders as $order) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $order->id, $order->title, $order->supplier->name, $order->statusLabel(), $order->requester?->name, $order->needed_by?->toDateString(),
                    number_format($order->total_cents / 100, 2, '.', ''), $order->submitted_at?->toDateString(), $order->decider?->name,
                    $order->decided_at?->toDateString(), $order->received_at?->toDateString(),
                ]), escape: '');
            }
            fclose($out);
        }, 'purchase-orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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
     * @return Builder<PurchaseOrder>
     */
    private function filtered(array $filters): Builder
    {
        return PurchaseOrder::query()
            ->when($filters['supplier'] !== '', fn (Builder $query) => $query->where('supplier_id', (int) $filters['supplier']))
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $number = ltrim($filters['q'], '#');
                $query->where(fn (Builder $match) => $match->whereRaw('lower(title) like ? escape \'!\'', [Like::contains(mb_strtolower($filters['q']))])
                    ->when(ctype_digit($number), fn (Builder $byNumber) => $byNumber->orWhere('id', (int) $number)));
            });
    }

    /**
     * The order's fields and its non-blank lines, with prices in cents.
     *
     * @return array{0: array<string, mixed>, 1: list<array{description: string, stock_item_id: ?int, quantity: int, unit_price_cents: int}>}
     */
    private function validated(Request $request, ?PurchaseOrder $order): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'supplier_id' => ['required', 'integer', Rule::exists(Supplier::class, 'id'), function (string $attribute, mixed $value, Closure $fail) use ($order): void {
                $supplier = Supplier::find($value);
                if ($supplier !== null && ! $supplier->canBeOrderedFrom() && $supplier->id !== $order?->supplier_id) {
                    $fail("{$supplier->name} is {$supplier->statusLabel()}, so it can’t be ordered from.");
                }
            }],
            'needed_by' => ['nullable', 'date'],
            'work_order_id' => ['nullable', 'integer', Rule::exists(WorkOrder::class, 'id')],
            'description' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'max:'.PurchaseOrder::MAX_LINES],
            'lines.*.description' => ['nullable', 'string', 'max:200'],
            'lines.*.stock_item_id' => ['nullable', 'integer', Rule::exists(StockItem::class, 'id')],
            'lines.*.quantity' => ['nullable', 'required_with:lines.*.description', 'integer', 'min:1', 'max:1000000'],
            'lines.*.unit_price' => ['nullable', 'required_with:lines.*.description', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'lines.*.quantity.required_with' => 'How many?',
            'lines.*.unit_price.required_with' => 'What does one cost?',
            'lines.*.unit_price.regex' => 'Use a price such as 12.50.',
        ]);

        $lines = collect($data['lines'])
            ->filter(fn (array $line): bool => trim((string) ($line['description'] ?? '')) !== '')
            ->map(fn (array $line): array => [
                'description' => trim($line['description']),
                'stock_item_id' => isset($line['stock_item_id']) ? (int) $line['stock_item_id'] : null,
                'quantity' => (int) $line['quantity'],
                'unit_price_cents' => PurchaseOrder::parseCents((string) $line['unit_price']),
            ])
            ->values()->all();

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one line.']);
        }

        if (! CurrentUser::get()->can('work_orders.view')) {
            $data['work_order_id'] = $order?->work_order_id;
        }

        return [collect($data)->except('lines')->all() + ['needed_by' => null, 'work_order_id' => null], $lines];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(PurchaseOrder $order): array
    {
        $me = CurrentUser::get();

        return [
            'order' => $order,
            'suppliers' => Supplier::where('status', 'approved')->orWhere('id', $order->supplier_id)->orderBy('name')->get(['id', 'name', 'status']),
            'workOrders' => $me->can('work_orders.view')
                ? WorkOrder::active()->orWhere('id', $order->work_order_id)->orderByDesc('id')->get(['id', 'title'])
                : null,
            'stockItems' => $me->can('stock.view') ? StockItem::orderBy('name')->get(['id', 'sku', 'name']) : null,
        ];
    }

    private function canNote(PurchaseOrder $order, User $person): bool
    {
        return $order->isRequestedBy($person) || $person->hasPermission('purchase_orders.edit') || $person->hasPermission('purchase_orders.approve');
    }

    /**
     * Emails the requester that their order was approved or rejected, after the response.
     */
    private function tellRequester(PurchaseOrder $order, User $actor, ?string $note, Mailer $mailer): void
    {
        $requester = $order->requester;
        if ($requester === null || $requester->is($actor) || ! $requester->wantsEmail('purchase_order_decided')) {
            return;
        }

        $values = [
            'order' => [
                'id' => $order->id,
                'title' => $order->title,
                'decision' => $order->status === 'approved' ? 'approved' : 'rejected',
                'supplier' => $order->supplier->name,
                'total' => PurchaseOrder::money($order->total_cents),
                'note' => $note ?? '—',
                'url' => route('purchase-orders.show', $order),
            ],
            'actor' => ['name' => $actor->name, 'username' => $actor->username],
        ];

        defer(function () use ($requester, $values, $actor, $mailer, $order): void {
            $template = EmailTemplate::where('key', 'purchase_order.decided')->first();
            if ($template !== null) {
                $mailer->send([strtolower($requester->email) => $requester->name], $template->subject, $template->body, $values, 'purchase', $actor, route('purchase-orders.show', $order), Mailer::templateAttachments($template));
            }
        });
    }
}
