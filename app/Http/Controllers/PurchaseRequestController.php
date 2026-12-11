<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Purchase requests: anyone asks for something to be bought, and
 * purchasing turn it into a draft purchase order or decline it.
 */
class PurchaseRequestController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $manages = $me->hasPermission('purchase_requests.manage');
        $tabs = $manages ? PurchaseRequest::TABS : ['mine' => 'Mine'];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : array_key_first($tabs);
        $waiting = PurchaseRequest::visibleTo($me)->where('status', 'pending')->get();

        return view('purchase-requests.index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'manages' => $manages,
            'requests' => PurchaseRequest::with(['requestedBy', 'purchaseOrder'])->visibleTo($me)->inTab($tab, $me)
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')->paginate(25)->withQueryString(),
            'waitingCount' => $waiting->count(),
            'waitingTooLong' => $waiting->filter->isWaitingTooLong()->count(),
            'waitingCents' => (int) $waiting->sum('estimate_cents'),
            'orderedThisMonth' => PurchaseRequest::visibleTo($me)->where('status', 'ordered')->where('decided_at', '>=', today()->startOfMonth())->count(),
            'suppliers' => Supplier::orderBy('name')->get()->filter->canBeOrderedFrom()->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'max:200'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'estimate' => ['nullable', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'needed_by' => ['nullable', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
            'link' => ['nullable', 'url:http,https', 'max:500'],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
        ], [
            'estimate.regex' => 'Give the rough cost in pounds, e.g. 45 or 1,250.00.',
            'needed_by.after_or_equal' => 'That day has gone.',
            'reason.required' => 'Say what it’s for, so purchasing can decide.',
            'link.url' => 'Paste the whole web address, starting https://.',
        ]);

        $me = CurrentUser::get();
        $purchase = PurchaseRequest::create([
            'requested_by_id' => $me->id,
            'item' => trim($data['item']),
            'quantity' => (int) $data['quantity'],
            'estimate_cents' => filled($data['estimate'] ?? null) ? PurchaseOrder::parseCents($data['estimate']) : null,
            'needed_by' => $data['needed_by'] ?? null,
            'reason' => trim($data['reason']),
            'link' => filled($data['link'] ?? null) ? trim($data['link']) : null,
            'supplier_id' => $data['supplier_id'] ?? null,
            'status' => 'pending',
        ]);

        Notification::send(
            User::whoCan('purchase_requests.manage')->reject(fn (User $user): bool => $user->id === $me->id),
            new DueDateReminder(
                "Purchase request: {$purchase->quantity} × {$purchase->item}",
                $me->name.($purchase->estimate_cents !== null ? ', about '.PurchaseOrder::money($purchase->estimate_cents) : '').($purchase->needed_by ? ', needed by '.$purchase->needed_by->format('D j M') : '').'.',
                route('purchase-requests.show', $purchase, false),
            ),
        );

        return redirect()->route('purchase-requests.show', $purchase)->with('status', "Sent {$purchase->number()} to purchasing. You’ll hear when it’s ordered.");
    }

    public function show(PurchaseRequest $purchaseRequest): View
    {
        abort_unless($purchaseRequest->isVisibleTo(CurrentUser::get()), 404);

        return view('purchase-requests.show', [
            'purchase' => $purchaseRequest->load(['requestedBy', 'decidedBy', 'supplier', 'purchaseOrder']),
            'suppliers' => Supplier::orderBy('name')->get()->filter->canBeOrderedFrom()->values(),
        ]);
    }

    /**
     * Raises a draft purchase order for the request, for purchasing to
     * check and submit.
     */
    public function order(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($me->hasPermission('purchase_orders.create'), 403);
        abort_unless($purchaseRequest->isPending(), 409, 'This request has already been dealt with; reload the page.');
        $data = $request->validateWithBag('order', [
            'supplier_id' => ['required', 'integer', Rule::exists(Supplier::class, 'id')],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'unit_price' => ['required', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'supplier_id.required' => 'Pick who to order it from.',
            'unit_price.regex' => 'Give the price of one in pounds, e.g. 4.50.',
        ]);

        $supplier = Supplier::findOrFail($data['supplier_id']);
        if (! $supplier->canBeOrderedFrom()) {
            throw ValidationException::withMessages(['supplier_id' => "{$supplier->name} is ".mb_strtolower(Supplier::STATUSES[$supplier->status] ?? $supplier->status).', so nothing can be ordered from them.'])->errorBag('order');
        }

        $order = DB::connection($purchaseRequest->getConnectionName())->transaction(function () use ($purchaseRequest, $supplier, $data, $me): PurchaseOrder {
            $order = PurchaseOrder::create([
                'title' => $purchaseRequest->item,
                'supplier_id' => $supplier->id,
                'requested_by_id' => $me->id,
                'status' => 'draft',
                'needed_by' => $purchaseRequest->needed_by,
                'description' => "{$purchaseRequest->number()} from {$purchaseRequest->requestedBy?->name}: {$purchaseRequest->reason}".($purchaseRequest->link ? "\n{$purchaseRequest->link}" : ''),
            ]);
            $order->replaceLines([[
                'description' => $purchaseRequest->item,
                'quantity' => (int) $data['quantity'],
                'unit_price_cents' => PurchaseOrder::parseCents($data['unit_price']),
            ]]);
            $order->notes()->create(['user_id' => $me->id, 'change' => "created it from purchase request {$purchaseRequest->number()}"]);
            $this->decide($purchaseRequest, ['status' => 'ordered', 'purchase_order_id' => $order->id, 'supplier_id' => $supplier->id], $me);

            return $order;
        });

        $this->tellRequester($purchaseRequest, "Ordering: {$purchaseRequest->item}", "{$me->name} raised purchase order #{$order->id} with {$supplier->name}.");

        return redirect()->route('purchase-orders.show', $order)->with('status', "Purchase order #{$order->id} saved as a draft from {$purchaseRequest->number()}. Check it and submit it.");
    }

    public function decline(Request $request, PurchaseRequest $purchaseRequest): RedirectResponse
    {
        abort_unless($purchaseRequest->isPending(), 409, 'This request has already been dealt with; reload the page.');
        $data = $request->validateWithBag('decline', [
            'decision_note' => ['required', 'string', 'max:300'],
        ], ['decision_note.required' => 'Say why, so they know what to do instead.']);

        $me = CurrentUser::get();
        $this->decide($purchaseRequest, ['status' => 'declined', 'decision_note' => trim($data['decision_note'])], $me);
        $this->tellRequester($purchaseRequest, "Not ordered: {$purchaseRequest->item}", "{$me->name}: {$purchaseRequest->decision_note}");

        return redirect()->route('purchase-requests.show', $purchaseRequest)->with('status', "Declined {$purchaseRequest->number()}. {$purchaseRequest->requestedBy?->name} has been told.");
    }

    public function withdraw(PurchaseRequest $purchaseRequest): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($purchaseRequest->requested_by_id === $me->id, 403);
        abort_unless($purchaseRequest->isPending(), 409, 'This request has already been dealt with; reload the page.');
        $this->decide($purchaseRequest, ['status' => 'withdrawn'], $me);

        return redirect()->route('purchase-requests.show', $purchaseRequest)->with('status', "Withdrew {$purchaseRequest->number()}.");
    }

    /**
     * Closes the request only if it is still waiting, so two people can't
     * both deal with it.
     *
     * @param  array<string, mixed>  $changes
     */
    private function decide(PurchaseRequest $purchaseRequest, array $changes, User $me): void
    {
        $changes += ['decided_by_id' => $me->id, 'decided_at' => now()];
        $updated = PurchaseRequest::whereKey($purchaseRequest->id)->where('status', 'pending')->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This request has already been dealt with; reload the page.');
        $purchaseRequest->forceFill($changes)->syncOriginal();
    }

    private function tellRequester(PurchaseRequest $purchaseRequest, string $title, string $detail): void
    {
        $requester = $purchaseRequest->requestedBy;
        if ($requester !== null && $requester->id !== CurrentUser::get()->id) {
            $requester->notify(new DueDateReminder($title, $detail, route('purchase-requests.show', $purchaseRequest, false)));
        }
    }
}
