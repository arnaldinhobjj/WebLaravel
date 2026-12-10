<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Shift swaps: someone offers one of their shifts to a colleague or to
 * anyone, a colleague takes it, and a rota planner approves the swap,
 * which moves the shift to them.
 */
class ShiftSwapController extends Controller
{
    private const CHANGED = 'This swap has changed since you opened it. Reload the page to see where it stands.';

    public const TABS = ['offers' => 'Up for grabs', 'mine' => 'Mine', 'approve' => 'To approve'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $mayApprove = $me->can('shifts.edit');
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) && ($tab !== 'approve' || $mayApprove) ? $tab : 'offers';

        $swaps = ShiftSwap::with(['shift', 'from', 'offeredTo', 'takenBy', 'decidedBy'])
            ->when($tab === 'offers', fn (Builder $query) => $query->where('status', 'offered')->where('from_user_id', '!=', $me->id)
                ->where(fn (Builder $for) => $for->whereNull('offered_to_id')->orWhere('offered_to_id', $me->id))
                ->whereHas('shift', fn (Builder $shift) => $shift->where('starts_at', '>', now())))
            ->when($tab === 'mine', fn (Builder $query) => $query->where(fn (Builder $mine) => $mine->where('from_user_id', $me->id)->orWhere('taken_by_id', $me->id))
                ->where('updated_at', '>=', now()->subDays(60)))
            ->when($tab === 'approve', fn (Builder $query) => $query->where('status', 'taken'))
            ->latest('id')->limit(200)->get()
            ->sortBy(fn (ShiftSwap $swap): string => $swap->shift?->starts_at->format('YmdHi') ?? '')->values();

        return view('shift-swaps.index', [
            'tab' => $tab,
            'mayApprove' => $mayApprove,
            'swaps' => $swaps,
            'myShifts' => Shift::where('user_id', $me->id)->where('starts_at', '>', now())->where('starts_at', '<', now()->addDays(ShiftSwap::OFFER_DAYS))
                ->whereDoesntHave('swaps', fn (Builder $swap) => $swap->open())->orderBy('starts_at')->get(),
            'colleagues' => User::whereKeyNot($me->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validateWithBag('offer', [
            'shift_id' => ['required', 'integer', Rule::exists(Shift::class, 'id')->where('user_id', $me->id)->where(fn ($query) => $query->where('starts_at', '>', now()))],
            'offered_to_id' => ['nullable', 'integer', Rule::exists(User::class, 'id'), Rule::notIn([$me->id])],
            'reason' => ['nullable', 'string', 'max:300'],
        ], [
            'shift_id.exists' => 'Pick one of your shifts that hasn’t started yet.',
            'offered_to_id.not_in' => 'Offer it to someone else.',
        ]);

        if (ShiftSwap::open()->where('shift_id', $data['shift_id'])->exists()) {
            throw ValidationException::withMessages(['shift_id' => 'You’ve already offered this shift.'])->errorBag('offer');
        }

        $swap = ShiftSwap::create([...$data, 'from_user_id' => $me->id, 'status' => 'offered']);

        return redirect()->route('shift-swaps.index', ['tab' => 'mine'])->with('status', $swap->offeredTo
            ? "Offered to {$swap->offeredTo->name}. It stays your shift until a rota planner approves the swap."
            : 'Offered to anyone who can take it. It stays your shift until a rota planner approves the swap.');
    }

    public function take(ShiftSwap $swap): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($swap->canBeTakenBy($me), 403);
        $this->ensureFree($me, $swap, 'take');

        abort_unless($this->moveOn($swap, ['taken_by_id' => $me->id, 'status' => 'taken']), 409, 'Someone else took this shift first, or the offer was withdrawn.');

        return redirect()->route('shift-swaps.index', ['tab' => 'mine'])->with('status', 'You’ve taken it. A rota planner will approve the swap.');
    }

    public function decide(Request $request, ShiftSwap $swap): RedirectResponse
    {
        abort_unless($swap->status === 'taken', 409, 'Only a taken shift can be approved or declined.');
        $me = CurrentUser::get();
        $data = $request->validateWithBag('decision'.$swap->id, [
            'decision' => ['required', Rule::in(['approved', 'declined'])],
            'decision_note' => ['nullable', 'string', 'max:300', 'required_if:decision,declined'],
        ], ['decision_note.required_if' => 'Say why, so they both know.']);

        if ($data['decision'] === 'approved') {
            $shift = $swap->shift;
            if ($shift === null || $shift->user_id !== $swap->from_user_id || ! $shift->starts_at->isFuture()) {
                throw ValidationException::withMessages(['decision' => 'The shift has changed or started since it was offered, so it can’t be swapped.'])->errorBag('decision'.$swap->id);
            }
            $this->ensureFree($swap->takenBy, $swap, 'decision'.$swap->id);

            // Checked again with the person taking it locked, so two planners
            // approving different swaps to them can't give them two shifts at once.
            DB::connection(config('fortvale.connections.people'))->transaction(function () use ($swap, $shift, $data, $me): void {
                User::whereKey($swap->taken_by_id)->lockForUpdate()->first();
                $this->ensureFree($swap->takenBy, $swap, 'decision'.$swap->id);
                abort_unless($this->moveOn($swap, ['status' => 'approved', 'decision_note' => $data['decision_note'] ?? null, 'decided_by_id' => $me->id, 'decided_at' => now()]), 409, self::CHANGED);
                abort_unless(Shift::whereKey($shift->id)->where('user_id', $swap->from_user_id)->update(['user_id' => $swap->taken_by_id]) === 1, 409, self::CHANGED);
            });
        } else {
            abort_unless($this->moveOn($swap, ['status' => 'declined', 'decision_note' => $data['decision_note'], 'decided_by_id' => $me->id, 'decided_at' => now()]), 409, self::CHANGED);
        }

        $when = $swap->shift?->starts_at->format('D j M') ?? 'the shift';
        $reminder = new DueDateReminder(
            $data['decision'] === 'approved' ? "Shift swap approved: {$when}" : "Shift swap declined: {$when}",
            $data['decision'] === 'approved' ? "The shift is now {$swap->takenBy->name}’s." : "It stays with {$swap->from->name}: {$data['decision_note']}",
            route('shift-swaps.index', ['tab' => 'mine'], false),
        );
        Notification::send(collect([$swap->from, $swap->takenBy])->filter()->reject(fn ($person) => $person->id === $me->id), $reminder);

        return redirect()->route('shift-swaps.index', ['tab' => 'approve'])->with('status', $data['decision'] === 'approved'
            ? "Approved. The shift is now {$swap->takenBy->name}’s."
            : 'Declined. The shift stays with '.$swap->from->name.'.');
    }

    public function cancel(ShiftSwap $swap): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($swap->from_user_id === $me->id || $me->can('shifts.edit'), 403);
        abort_unless(in_array($swap->status, ShiftSwap::OPEN, true), 409, 'This swap is already closed.');

        abort_unless($this->moveOn($swap, ['status' => 'cancelled']), 409, self::CHANGED);

        return redirect()->route('shift-swaps.index', ['tab' => 'mine'])->with('status', 'Offer withdrawn. The shift stays yours.');
    }

    /**
     * Saves the changes only if nobody has moved the swap on since it was
     * loaded: it must still have the same status and taker, so two people
     * acting on it at once can't both succeed.
     *
     * @param  array<string, mixed>  $changes
     */
    private function moveOn(ShiftSwap $swap, array $changes): bool
    {
        $moved = ShiftSwap::query()->whereKey($swap->id)->where('status', $swap->status)
            ->where(fn ($query) => $swap->taken_by_id === null ? $query->whereNull('taken_by_id') : $query->where('taken_by_id', $swap->taken_by_id))
            ->update($changes) === 1;
        if ($moved) {
            $swap->forceFill($changes)->syncOriginal();
        }

        return $moved;
    }

    /**
     * Refuses when $person already has a shift that overlaps the one on offer.
     */
    private function ensureFree(?User $person, ShiftSwap $swap, string $bag): void
    {
        $shift = $swap->shift;
        if ($person !== null && $shift !== null && Shift::where('user_id', $person->id)->whereKeyNot($shift->id)->overlapping($shift->starts_at, $shift->ends_at)->exists()) {
            throw ValidationException::withMessages(['shift_id' => "{$person->name} already has a shift that overlaps it."])->errorBag($bag);
        }
    }
}
