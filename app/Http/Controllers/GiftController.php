<?php

namespace App\Http\Controllers;

use App\Models\Gift;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gifts and hospitality: everyone declares what they were offered or gave,
 * small things are just noted, and managers approve or decline the rest.
 */
class GiftController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $manages = $me->hasPermission('gifts.manage');
        $tabs = $manages ? Gift::TABS : ['mine' => 'Mine'];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : array_key_first($tabs);
        $thisYear = Gift::visibleTo($me)->whereDate('occurred_on', '>=', today()->startOfYear())->whereIn('status', ['noted', 'approved', 'pending']);

        return view('gifts.index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'manages' => $manages,
            'gifts' => Gift::with(['user', 'supplier'])->visibleTo($me)->inTab($tab, $me)
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('occurred_on')->orderByDesc('id')->paginate(25)->withQueryString(),
            'waiting' => Gift::visibleTo($me)->where('status', 'pending')->count(),
            'yearCount' => (clone $thisYear)->count(),
            'yearCents' => (int) (clone $thisYear)->sum('value_cents'),
            'notGivenBack' => Gift::visibleTo($me)->where('status', 'declined')->where('direction', 'received')->whereNull('given_back_on')->count(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(array_keys(Gift::DIRECTIONS))],
            'kind' => ['required', Rule::in(array_keys(Gift::KINDS))],
            'counterparty' => ['required', 'string', 'max:150'],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'description' => ['required', 'string', 'max:300'],
            'value' => ['required', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'occurred_on' => ['required', 'date', 'after_or_equal:'.today()->subYear()->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString()],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'counterparty.required' => 'Say who it’s from or for.',
            'value.regex' => 'Give a rough value in pounds, e.g. 40 or 120.00.',
            'occurred_on.after_or_equal' => 'Declare gifts within a year.',
            'occurred_on.before_or_equal' => 'That’s more than a year away.',
        ]);

        $me = CurrentUser::get();
        $value = PurchaseOrder::parseCents($data['value']);
        $gift = Gift::create([
            'user_id' => $me->id,
            'direction' => $data['direction'],
            'kind' => $data['kind'],
            'counterparty' => trim($data['counterparty']),
            'supplier_id' => $data['supplier_id'] ?? null,
            'description' => trim($data['description']),
            'value_cents' => $value,
            'occurred_on' => $data['occurred_on'],
            'reason' => filled($data['reason'] ?? null) ? trim($data['reason']) : null,
            'status' => Gift::needsApproval($value) ? 'pending' : 'noted',
        ]);

        if ($gift->isPending()) {
            Notification::send(
                User::whoCan('gifts.manage')->reject(fn (User $user): bool => $user->id === $me->id),
                new DueDateReminder("Gift to decide: {$gift->title()}", "{$me->name}, ".PurchaseOrder::money($value).": {$gift->description}", route('gifts.show', $gift, false)),
            );

            return redirect()->route('gifts.show', $gift)->with('status', 'Declared. It’s worth '.PurchaseOrder::money(Gift::APPROVAL_FROM_CENTS).' or more, so a manager will approve or decline it.');
        }

        return redirect()->route('gifts.show', $gift)->with('status', 'Declared and noted. Nothing more to do.');
    }

    public function show(Gift $gift): View
    {
        $me = CurrentUser::get();
        abort_unless($gift->isVisibleTo($me), 404);

        return view('gifts.show', [
            'gift' => $gift->load(['user', 'decidedBy', 'supplier']),
            'earlier' => Gift::with('user')->visibleTo($me)->where('id', '!=', $gift->id)->where('counterparty', $gift->counterparty)->whereIn('status', ['noted', 'approved', 'pending'])
                ->whereDate('occurred_on', '>=', today()->subYear())->orderByDesc('occurred_on')->limit(10)->get(),
        ]);
    }

    public function decide(Request $request, Gift $gift): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($gift->user_id === $me->id, 403, 'Someone else decides on your own gifts.');
        abort_unless($gift->isPending(), 409, 'This has already been decided; reload the page.');
        $data = $request->validateWithBag('decide', [
            'decision' => ['required', Rule::in(['approved', 'declined'])],
            'decision_note' => ['nullable', 'required_if:decision,declined', 'string', 'max:300'],
        ], ['decision_note.required_if' => 'Say why, so they know what to do.']);

        $changes = ['status' => $data['decision'], 'decided_by_id' => $me->id, 'decided_at' => now(), 'decision_note' => filled($data['decision_note'] ?? null) ? trim($data['decision_note']) : null];
        $updated = Gift::whereKey($gift->id)->where('status', 'pending')->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This has already been decided; reload the page.');
        $gift->forceFill($changes)->syncOriginal();

        $approved = $gift->status === 'approved';
        $detail = $approved ? "{$me->name} approved it." : "{$me->name}: {$gift->decision_note}".($gift->mustBeGivenBack() ? ' Please give it back and mark it on the page.' : '');
        $gift->user?->notify(new DueDateReminder(($approved ? 'Approved: ' : 'Declined: ').$gift->title(), $detail, route('gifts.show', $gift, false)));

        return redirect()->route('gifts.show', $gift)->with('status', ($approved ? 'Approved. ' : 'Declined. ').($gift->user?->name ?? 'They').' has been told.');
    }

    /**
     * The person gave back a declined gift.
     */
    public function giveBack(Request $request, Gift $gift): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($gift->user_id === $me->id || $me->hasPermission('gifts.manage'), 403);
        abort_unless($gift->mustBeGivenBack(), 409, 'There’s nothing to give back; reload the page.');
        $data = $request->validateWithBag('giveBack', [
            'given_back_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$gift->occurred_on->toDateString()],
        ], ['given_back_on.before_or_equal' => 'That day hasn’t come yet.']);

        Gift::whereKey($gift->id)->whereNull('given_back_on')->update(['given_back_on' => $data['given_back_on'], 'updated_at' => now()]);

        return redirect()->route('gifts.show', $gift)->with('status', 'Marked as given back.');
    }

    public function withdraw(Gift $gift): RedirectResponse
    {
        abort_unless($gift->user_id === CurrentUser::get()->id, 403);
        abort_unless($gift->isPending(), 409, 'This has already been decided; reload the page.');
        $updated = Gift::whereKey($gift->id)->where('status', 'pending')->update(['status' => 'withdrawn', 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This has already been decided; reload the page.');

        return redirect()->route('gifts.show', $gift)->with('status', 'Withdrawn.');
    }
}
