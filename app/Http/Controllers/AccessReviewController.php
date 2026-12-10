<?php

namespace App\Http\Controllers;

use App\Models\AccessReview;
use App\Models\AccessReviewEntry;
use App\Models\LeaverChecklist;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Access reviews: a list of the accounts on a system, kept, removed or
 * changed by the reviewer, with removals and changes made by IT before
 * the review is closed. Reviewers open their own reviews without any
 * access review permission.
 */
class AccessReviewController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = $request->query('tab') === 'done' ? 'done' : 'open';
        $open = AccessReview::with(['reviewer', 'entries'])->visibleTo($me)->where('status', 'open')->orderBy('due_on')->orderBy('id')->get();

        return view('access-reviews.index', [
            'tab' => $tab,
            'reviews' => $tab === 'open'
                ? $open
                : AccessReview::with(['reviewer', 'entries'])->visibleTo($me)->where('status', 'done')->orderByDesc('completed_on')->orderByDesc('id')->limit(200)->get(),
            'openCount' => $open->count(),
            'overdueCount' => $open->filter(fn (AccessReview $review): bool => $review->isOverdue())->count(),
            'toAction' => $open->sum(fn (AccessReview $review): int => $review->entries->filter(fn (AccessReviewEntry $entry): bool => $entry->needsAction())->count()),
            'removedThisYear' => AccessReviewEntry::where('decision', 'remove')->whereNotNull('actioned_at')->where('actioned_at', '>=', today()->startOfYear())
                ->whereIn('access_review_id', AccessReview::query()->visibleTo($me)->select('id'))->count(),
            'people' => $me->hasPermission('access_reviews.create') ? User::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'system' => ['required', 'string', 'max:100'],
            'reviewer_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'due_on' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addYear()->toDateString()],
            'repeat_every_months' => ['nullable', 'integer', Rule::in(array_keys(AccessReview::REPEATS))],
            'accounts' => ['required', 'string', 'max:50000'],
        ], [
            'system.required' => 'Say which system it is, e.g. “Finance system” or “Shared drive: HR”.',
            'reviewer_id.required' => 'Pick who reviews it: usually whoever owns the system or the team that uses it.',
            'due_on.after_or_equal' => 'That date has passed.',
            'accounts.required' => 'Paste the accounts, one per line.',
        ]);

        $accounts = $this->parseAccounts($data['accounts']);
        if ($accounts->isEmpty()) {
            throw ValidationException::withMessages(['accounts' => 'Paste the accounts, one per line.']);
        }
        if ($accounts->count() > AccessReview::MAX_ACCOUNTS) {
            throw ValidationException::withMessages(['accounts' => 'That’s more than '.AccessReview::MAX_ACCOUNTS.' accounts; split it into smaller reviews.']);
        }

        $me = CurrentUser::get();
        $review = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $accounts, $me): AccessReview {
            $review = AccessReview::create([...$data, 'status' => 'open', 'created_by_id' => $me->id]);
            $this->addEntries($review, $accounts);

            return $review;
        });

        $this->tellReviewer($review, $me);

        return redirect()->route('access-reviews.show', $review)->with('status', 'Review set up with '.$accounts->count().' '.str('account')->plural($accounts->count()).'.');
    }

    public function show(AccessReview $accessReview): View
    {
        abort_unless($accessReview->isVisibleTo(CurrentUser::get()), 404);
        $accessReview->load(['reviewer', 'createdBy', 'entries.user', 'entries.actionedBy']);

        return view('access-reviews.show', [
            'review' => $accessReview,
            'leavers' => LeaverChecklist::whereIn('user_id', $accessReview->entries->pluck('user_id')->filter()->unique())->pluck('leaves_on', 'user_id')
                ->map(fn ($date): string => substr((string) $date, 0, 10)),
        ]);
    }

    /**
     * Saves the reviewer's decisions. A decision on an account already
     * removed or changed stays as it is.
     */
    public function decide(Request $request, AccessReview $accessReview): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($accessReview->isVisibleTo($me), 404);
        abort_unless($accessReview->mayBeDecidedBy($me), 403);

        $data = $request->validateWithBag('decide', [
            'decisions' => ['required', 'array'],
            'decisions.*' => ['nullable', Rule::in(array_keys(AccessReviewEntry::DECISIONS))],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:300'],
        ], ['decisions.required' => 'Pick keep, remove or change for at least one account.']);

        $entries = $accessReview->entries()->whereNull('actioned_at')->get()->keyBy('id');
        $missingNotes = collect($data['decisions'])->filter(fn (?string $decision, $id): bool => $decision === 'change' && $entries->has((int) $id) && blank($data['notes'][$id] ?? null));
        if ($missingNotes->isNotEmpty()) {
            throw ValidationException::withMessages(['decisions' => 'Say what to change for '.$missingNotes->keys()->map(fn ($id): string => $entries[(int) $id]->account)->implode(', ').'.'])->errorBag('decide');
        }

        $saved = 0;
        DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $entries, $accessReview, &$saved): void {
            abort_unless(AccessReview::whereKey($accessReview->id)->where('status', 'open')->lockForUpdate()->exists(), 409, 'This review has just been closed; reload the page.');
            foreach ($data['decisions'] as $id => $decision) {
                $entry = $entries->get((int) $id);
                if ($entry === null || $decision === null) {
                    continue;
                }
                $note = filled($data['notes'][$id] ?? null) ? trim($data['notes'][$id]) : null;
                if ($entry->decision !== $decision || $entry->note !== $note) {
                    $saved += AccessReviewEntry::whereKey($entry->id)->whereNull('actioned_at')->update(['decision' => $decision, 'note' => $note, 'decided_at' => now(), 'updated_at' => now()]);
                }
            }
        });

        return redirect()->route('access-reviews.show', $accessReview)->with('status', $saved === 0 ? 'Nothing changed.' : 'Saved '.$saved.' '.str('decision')->plural($saved).'.');
    }

    /**
     * IT marks a removal or change as made. The form carries the decision
     * IT was shown and when it was made, so instructions the reviewer has
     * changed since can't be marked done by mistake. For a change, IT say
     * what access the account has now, which the next review starts from.
     */
    public function action(Request $request, AccessReview $accessReview, AccessReviewEntry $entry): RedirectResponse
    {
        abort_unless($entry->access_review_id === $accessReview->id, 404);
        $data = $request->validateWithBag('action', ['access_after' => ['nullable', 'string', 'max:100']]);
        $after = filled($data['access_after'] ?? null) ? trim($data['access_after']) : null;
        $entry = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($request, $accessReview, $entry, $after): AccessReviewEntry {
            $current = AccessReviewEntry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $asShown = $current->decision === $request->input('decision') && $current->decided_at?->format('Y-m-d H:i:s') === $request->input('decided_at');
            if ($asShown && $current->decision === 'change' && $current->actioned_at === null && $after === null) {
                throw ValidationException::withMessages(['access_after' => "Say what access {$current->account} has now, so the next review starts from it."])->errorBag('action');
            }
            $changed = $asShown ? AccessReviewEntry::whereKey($current->id)->whereIn('decision', ['remove', 'change'])->whereNull('actioned_at')
                ->whereIn('access_review_id', AccessReview::whereKey($accessReview->id)->where('status', 'open')->select('id'))
                ->update(['actioned_at' => now(), 'actioned_by_id' => CurrentUser::get()->id, 'access_after' => $current->decision === 'change' ? $after : null, 'updated_at' => now()]) : 0;
            abort_unless($changed === 1, 409, 'That has already been done, or the decision changed; reload the page.');

            return $current;
        });

        return redirect()->route('access-reviews.show', $accessReview)->with('status', ($entry->decision === 'remove' ? 'Removal' : 'Change').' for '.$entry->account.' marked as done.');
    }

    /**
     * Closes the review once every account is decided and every removal
     * and change is made, and schedules the next one when it repeats,
     * carrying over the accounts that stay with the access they have now.
     */
    public function complete(Request $request, AccessReview $accessReview): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($accessReview->isVisibleTo($me), 404);
        abort_unless($accessReview->mayBeDecidedBy($me), 403);
        $data = $request->validateWithBag('complete', ['summary' => ['nullable', 'string', 'max:1000']]);

        $next = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($accessReview, $data): ?AccessReview {
            abort_unless(AccessReview::whereKey($accessReview->id)->where('status', 'open')->lockForUpdate()->exists(), 409, 'This review has just been closed; reload the page.');
            $accessReview->load('entries');
            if ($still = $accessReview->stillToDo()) {
                throw ValidationException::withMessages(['summary' => 'Before closing it: '.lcfirst(implode(' ', $still))])->errorBag('complete');
            }

            $accessReview->update(['status' => 'done', 'completed_on' => today(), 'summary' => filled($data['summary'] ?? null) ? trim($data['summary']) : null]);
            if (! $accessReview->repeat_every_months) {
                return null;
            }

            $next = AccessReview::create([
                'system' => $accessReview->system, 'reviewer_id' => $accessReview->reviewer_id, 'repeat_every_months' => $accessReview->repeat_every_months,
                'due_on' => today()->addMonthsNoOverflow($accessReview->repeat_every_months), 'status' => 'open', 'created_by_id' => $accessReview->created_by_id,
            ]);
            $this->addEntries($next, $accessReview->entries->where('decision', '!=', 'remove')->map(fn (AccessReviewEntry $entry): array => [$entry->account, $entry->access_after ?? $entry->access])->values());

            return $next;
        });

        return redirect()->route('access-reviews.show', $accessReview)->with('status', 'Review closed.'.($next ? ' The next one is due by '.$next->due_on->format('j M Y').'.' : ''));
    }

    /**
     * One account per line, optionally followed by a comma or tab and the
     * access it has. Blank lines and repeats are dropped.
     *
     * @return Collection<int, array{0: string, 1: string|null}>
     */
    private function parseAccounts(string $text): Collection
    {
        return collect(preg_split('/\R/', $text))
            ->map(function (string $line): ?array {
                $parts = preg_split('/\s*[,\t]\s*/', trim($line), 2);
                $account = mb_substr(trim($parts[0] ?? ''), 0, 150);

                return $account === '' ? null : [$account, filled($parts[1] ?? null) ? mb_substr(trim($parts[1]), 0, 100) : null];
            })
            ->filter()
            ->unique(fn (array $account): string => mb_strtolower($account[0]))
            ->values();
    }

    /**
     * Adds the accounts, matched to people by email, username or name.
     *
     * @param  Collection<int, array{0: string, 1: string|null}>  $accounts
     */
    private function addEntries(AccessReview $review, Collection $accounts): void
    {
        $people = User::get(['id', 'name', 'username', 'email']);
        $byKey = [];
        foreach ($people as $person) {
            foreach ([$person->email, $person->username, $person->name] as $key) {
                if (filled($key)) {
                    $byKey[mb_strtolower($key)] ??= $person->id;
                }
            }
        }

        foreach ($accounts as [$account, $access]) {
            $review->entries()->create(['account' => $account, 'access' => $access, 'user_id' => $byKey[mb_strtolower($account)] ?? null]);
        }
    }

    private function tellReviewer(AccessReview $review, User $me): void
    {
        if ($review->reviewer && $review->reviewer_id !== $me->id) {
            $count = $review->entries()->count();
            $review->reviewer->notify(new DueDateReminder(
                "Review who has access to {$review->system}",
                $count.' '.str('account')->plural($count).'. Keep, remove or change each one by '.$review->due_on->format('j M').'.',
                route('access-reviews.show', $review),
            ));
        }
    }
}
