<?php

namespace App\Http\Controllers;

use App\Models\InterestConfirmation;
use App\Models\InterestDeclaration;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Declarations of interest: everyone declares what could clash with their
 * job and confirms once a year that it is up to date; managers review each
 * declaration and note what has been put in place.
 */
class InterestController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $manages = $me->hasPermission('interests.manage');
        $tabs = $manages ? InterestDeclaration::TABS : ['mine' => 'Mine'];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : array_key_first($tabs);
        $unconfirmed = $manages ? $this->unconfirmed() : collect();

        $declarations = InterestDeclaration::with(['user', 'supplier', 'reviewedBy'])->visibleTo($me)
            ->when($tab === 'review', fn (Builder $query) => $query->whereNull('reviewed_at')->current())
            ->when($tab === 'current', fn (Builder $query) => $query->current())
            ->when($tab === 'ended', fn (Builder $query) => $query->whereNotNull('ended_on')->whereDate('ended_on', '<', today()))
            ->when($tab === 'mine', fn (Builder $query) => $query->where('user_id', $me->id))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('interests.index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'manages' => $manages,
            'declarations' => $declarations,
            'unconfirmed' => $unconfirmed,
            'toReview' => InterestDeclaration::visibleTo($me)->whereNull('reviewed_at')->current()->count(),
            'currentCount' => InterestDeclaration::visibleTo($me)->current()->count(),
            'lastConfirmation' => InterestConfirmation::where('user_id', $me->id)->orderByDesc('confirmed_on')->first(),
            'iHaveCurrent' => InterestDeclaration::where('user_id', $me->id)->current()->exists(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(InterestDeclaration::KINDS))],
            'party' => ['required', 'string', 'max:150'],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'details' => ['required', 'string', 'max:1000'],
            'started_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'party.required' => 'Say which company, organisation or person it’s with.',
            'details.required' => 'Say what the interest is and how it could touch your work.',
            'started_on.before_or_equal' => 'That day hasn’t come yet.',
        ]);

        $me = CurrentUser::get();
        $declaration = InterestDeclaration::create([
            'user_id' => $me->id,
            'kind' => $data['kind'],
            'party' => trim($data['party']),
            'supplier_id' => $data['supplier_id'] ?? null,
            'details' => trim($data['details']),
            'started_on' => $data['started_on'] ?? null,
        ]);

        Notification::send(
            User::whoCan('interests.manage')->reject(fn (User $user): bool => $user->id === $me->id),
            new DueDateReminder("Interest to review: {$me->name}", "{$declaration->kindLabel()}: {$declaration->party}.", route('interests.index', ['tab' => 'review'], false)),
        );

        return redirect()->route('interests.index', ['tab' => 'mine'])->with('status', 'Declared. A manager will review it and tell you if anything needs to change.');
    }

    /**
     * The interest has come to an end: the shares sold, the role given up.
     */
    public function end(Request $request, InterestDeclaration $interestDeclaration): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($interestDeclaration->isVisibleTo($me), 404);
        abort_unless($interestDeclaration->ended_on === null, 409, 'This has already ended; reload the page.');
        abort_unless($interestDeclaration->canBeEndedBy($me), 403);
        $bag = "end{$interestDeclaration->id}";
        $data = $request->validateWithBag($bag, [
            'ended_on' => ['required', 'date', 'before_or_equal:today', ...($interestDeclaration->started_on ? ['after_or_equal:'.$interestDeclaration->started_on->toDateString()] : [])],
        ], ['ended_on.before_or_equal' => 'That day hasn’t come yet.']);

        $updated = InterestDeclaration::whereKey($interestDeclaration->id)->whereNull('ended_on')->update(['ended_on' => $data['ended_on'], 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This has already ended; reload the page.');

        return back()->with('status', "Marked the interest in {$interestDeclaration->party} as ended.");
    }

    public function review(Request $request, InterestDeclaration $interestDeclaration): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($interestDeclaration->user_id === $me->id, 403, 'Someone else reviews your own declarations.');
        abort_if($interestDeclaration->isReviewed(), 409, 'This has already been reviewed; reload the page.');
        $data = $request->validateWithBag("review{$interestDeclaration->id}", [
            'review_note' => ['required', 'string', 'max:500'],
        ], ['review_note.required' => 'Say what’s been put in place, or that nothing needs to change.']);

        $changes = ['reviewed_by_id' => $me->id, 'reviewed_at' => now(), 'review_note' => trim($data['review_note'])];
        $updated = InterestDeclaration::whereKey($interestDeclaration->id)->whereNull('reviewed_at')->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This has already been reviewed; reload the page.');

        $interestDeclaration->user?->notify(new DueDateReminder("Reviewed: your interest in {$interestDeclaration->party}", "{$me->name}: {$changes['review_note']}", route('interests.index', ['tab' => 'mine'], false)));

        return back()->with('status', 'Reviewed. '.($interestDeclaration->user?->name ?? 'They').' has been told.');
    }

    /**
     * The yearly "what I've declared is up to date" (or "I have nothing to
     * declare"), at most once a day.
     */
    public function confirm(Request $request): RedirectResponse
    {
        $nothing = $request->boolean('nothing_to_declare');
        $me = CurrentUser::get();
        if ($nothing && InterestDeclaration::where('user_id', $me->id)->current()->exists()) {
            throw ValidationException::withMessages(['confirm' => 'You have current declarations. Mark them as ended first, or confirm they’re up to date.'])->errorBag('confirm');
        }

        $confirmation = InterestConfirmation::where('user_id', $me->id)->whereDate('confirmed_on', today())->first()
            ?? new InterestConfirmation(['user_id' => $me->id, 'confirmed_on' => today()]);
        $confirmation->fill(['nothing_to_declare' => $nothing])->save();

        return redirect()->route('interests.index', ['tab' => 'mine'])->with('status', $nothing ? 'Thanks. Recorded that you have nothing to declare.' : 'Thanks. Recorded that your declarations are up to date.');
    }

    /**
     * People who haven't confirmed within CONFIRM_EVERY_DAYS, with the day
     * they last did, if ever.
     *
     * @return Collection<int, array{user: User, last: ?string}>
     */
    private function unconfirmed(): Collection
    {
        $last = InterestConfirmation::query()->selectRaw('user_id, max(confirmed_on) as last_on')->groupBy('user_id')->pluck('last_on', 'user_id');
        $since = today()->subDays(InterestDeclaration::CONFIRM_EVERY_DAYS);

        return User::orderBy('name')->get()
            ->map(fn (User $user): array => ['user' => $user, 'last' => $last->get($user->id) === null ? null : substr((string) $last->get($user->id), 0, 10)])
            ->filter(fn (array $row): bool => $row['last'] === null || $row['last'] <= $since->toDateString())
            ->values();
    }
}
