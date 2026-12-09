<?php

namespace App\Http\Controllers;

use App\Models\SupplyRequest;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * People ask stores for stationery and consumables; stores fulfil or
 * decline each request and the person is told.
 */
class SupplyRequestController extends Controller
{
    public const TABS = ['mine' => 'Mine', 'waiting' => 'Waiting', 'done' => 'Handled'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $canHandle = $me->can('supplies.edit');
        $tab = $request->query('tab');
        if (! is_string($tab) || ! array_key_exists($tab, self::TABS) || ($tab !== 'mine' && ! $canHandle)) {
            $tab = $canHandle ? 'waiting' : 'mine';
        }

        $query = SupplyRequest::with(['user', 'handledBy']);
        match ($tab) {
            'mine' => $query->whereBelongsTo($me)->latest()->latest('id'),
            'waiting' => $query->waiting()->oldest()->oldest('id'),
            'done' => $query->whereIn('status', ['fulfilled', 'declined'])->latest('handled_at')->latest('id'),
        };

        return view('supplies.index', [
            'tab' => $tab,
            'tabs' => $canHandle ? self::TABS : ['mine' => self::TABS['mine']],
            'canHandle' => $canHandle,
            'requests' => $query->paginate(30)->withQueryString(),
            'waitingCount' => $canHandle ? SupplyRequest::waiting()->count() : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'item' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        SupplyRequest::create($data + ['user_id' => CurrentUser::get()->id]);

        return redirect()->route('supplies.index', ['tab' => 'mine'])->with('status', "Asked stores for {$data['quantity']} × {$data['item']}.");
    }

    /**
     * Stores mark a waiting request fulfilled or declined (a reason is needed
     * to decline). Only a request still waiting changes, so two people
     * handling it at once can't both act on it.
     */
    public function handle(Request $request, SupplyRequest $supplyRequest): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', 'in:fulfilled,declined'],
            'response' => ['nullable', 'required_if:outcome,declined', 'string', 'max:300'],
        ], ['response.required_if' => 'Say why it’s declined.']);
        $me = CurrentUser::get();

        $changed = SupplyRequest::whereKey($supplyRequest->id)->waiting()->update([
            'status' => $data['outcome'], 'response' => $data['response'] ?? null, 'handled_by_id' => $me->id, 'handled_at' => now(),
        ]);
        if ($changed === 0) {
            return back()->with('status', 'That request has already been dealt with.');
        }

        $supplyRequest->refresh();
        $title = $data['outcome'] === 'fulfilled'
            ? "Your {$supplyRequest->item} is ready to collect"
            : "Your request for {$supplyRequest->item} was declined";
        $supplyRequest->user->notify(new DueDateReminder($title, $supplyRequest->response ?? '', route('supplies.index', ['tab' => 'mine'], false)));

        return back()->with('status', ($data['outcome'] === 'fulfilled' ? 'Fulfilled' : 'Declined')." {$supplyRequest->quantity} × {$supplyRequest->item} for {$supplyRequest->user->name}.");
    }

    /**
     * The person who asked can cancel a request stores haven't dealt with yet.
     */
    public function cancel(SupplyRequest $supplyRequest): RedirectResponse
    {
        abort_unless($supplyRequest->user_id === CurrentUser::get()->id, 403);

        $changed = SupplyRequest::whereKey($supplyRequest->id)->waiting()->update(['status' => 'cancelled']);

        return back()->with('status', $changed ? 'Request cancelled.' : 'Stores have already dealt with that request.');
    }
}
