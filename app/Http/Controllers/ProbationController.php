<?php

namespace App\Http\Controllers;

use App\Models\Probation;
use App\Models\ProbationReview;
use App\Models\User;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Probation for new starters. HR start one; the person's manager holds the
 * midpoint and end reviews, and the end review passes, extends or ends it.
 */
class ProbationController extends Controller
{
    public const TABS = ['open' => 'In probation', 'closed' => 'Finished'];

    /** Order open probations by how soon they need something. */
    private const ORDER = ['overdue' => 0, 'final_due' => 1, 'midpoint_due' => 2, 'on_track' => 3];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'open';
        $me = CurrentUser::get();
        $seesAll = $me->can('probation.view_all');

        $all = Probation::with(['user.manager', 'reviews'])
            ->when(! $seesAll, fn (Builder $query) => $query->where(fn (Builder $mine) => $mine
                ->where('user_id', $me->id)
                ->orWhereHas('user', fn (Builder $person) => $person->where('manager_id', $me->id))))
            ->get();
        $open = $all->whereNull('outcome');
        $counts = $open->countBy(fn (Probation $probation): string => $probation->status());

        $probations = $tab === 'open'
            ? $open->sortBy(fn (Probation $probation): string => self::ORDER[$probation->status()].$probation->ends_on->format('Ymd'))->values()
            : $all->whereNotNull('outcome')->sortByDesc(fn (Probation $probation): string => $probation->closed_on->format('Ymd'))->values();

        return view('probation.index', [
            'tab' => $tab,
            'probations' => $probations,
            'counts' => $counts,
            'seesAll' => $seesAll,
            'newStarters' => $seesAll && $me->can('probation.edit')
                ? User::whereDoesntHave('probation')->orderBy('name')->get(['id', 'name', 'started_on'])
                : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(CurrentUser::get()->can('probation.view_all'), 403);
        $data = $request->validateWithBag('probation', [
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id'), Rule::unique(Probation::class, 'user_id')],
            'starts_on' => ['required', 'date', 'after:-1 year'],
            'months' => ['required', 'integer', 'min:1', 'max:'.Probation::MAX_MONTHS],
        ], [
            'user_id.unique' => 'They already have a probation on file.',
            'starts_on.after' => 'Probation has to have started within the last year.',
            'months.max' => 'Probation can’t be longer than '.Probation::MAX_MONTHS.' months.',
        ]);

        $startsOn = CarbonImmutable::parse($data['starts_on']);
        $endsOn = $startsOn->addMonthsNoOverflow((int) $data['months']);
        $probation = Probation::create([
            'user_id' => $data['user_id'],
            'starts_on' => $startsOn,
            'midpoint_on' => $startsOn->addDays(intdiv((int) $startsOn->diffInDays($endsOn), 2)),
            'ends_on' => $endsOn,
            'created_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('probation.show', $probation)
            ->with('status', "Probation started. Midpoint review due {$probation->midpoint_on->format('j M Y')}; it ends {$probation->ends_on->format('j M Y')}.");
    }

    public function show(Probation $probation): View
    {
        $me = CurrentUser::get();
        abort_unless($probation->isVisibleTo($me), 404);

        return view('probation.show', [
            'probation' => $probation->load(['user.manager', 'reviews.reviewer']),
            'mayReview' => $probation->outcome === null && $probation->mayBeReviewedBy($me),
        ]);
    }

    public function storeReview(Request $request, Probation $probation): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($probation->isVisibleTo($me), 404);
        abort_unless($probation->mayBeReviewedBy($me), 403);

        $stage = $request->input('stage');
        $data = $request->validateWithBag('review', [
            'stage' => ['required', Rule::in(array_keys(ProbationReview::STAGES))],
            'held_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$probation->starts_on->toDateString()],
            'outcome' => ['required', Rule::in(array_keys(ProbationReview::OUTCOMES[is_string($stage) && isset(ProbationReview::OUTCOMES[$stage]) ? $stage : 'final']))],
            'extended_to' => ['nullable', 'date', 'required_if:outcome,extended', Rule::prohibitedIf($request->input('outcome') !== 'extended'),
                'after:'.$probation->ends_on->toDateString(), 'before_or_equal:'.$probation->ends_on->copy()->addMonthsNoOverflow(ProbationReview::MAX_EXTENSION_MONTHS)->toDateString()],
            'notes' => ['required', 'string', 'max:2000'],
        ], [
            'held_on.before_or_equal' => 'The review can’t be in the future.',
            'held_on.after_or_equal' => 'The review can’t be before their probation started.',
            'outcome.in' => 'Pick an outcome for this kind of review.',
            'extended_to.required_if' => 'Give the new end date.',
            'extended_to.prohibited' => 'Only give a new end date when extending.',
            'extended_to.after' => 'The new end date has to be after '.$probation->ends_on->format('j M Y').'.',
            'extended_to.before_or_equal' => 'Probation can be extended by up to '.ProbationReview::MAX_EXTENSION_MONTHS.' months at a time.',
            'notes.required' => 'Write down what you talked about and agreed.',
        ]);

        $this->ensureOpenFor($probation, $data['stage']);

        // Looked at again with it locked, so a review sent at the same time
        // as someone else's can't undo theirs.
        $probation = DB::connection($probation->getConnectionName())->transaction(function () use ($probation, $data, $me): Probation {
            $current = Probation::with('reviews')->whereKey($probation->id)->lockForUpdate()->firstOrFail();
            $this->ensureOpenFor($current, $data['stage']);
            if ($data['outcome'] === 'extended' && ! $current->ends_on->equalTo($probation->ends_on)) {
                throw ValidationException::withMessages(['extended_to' => 'Someone else has just changed when it ends; reload the page.'])->errorBag('review');
            }

            $current->reviews()->create([
                'stage' => $data['stage'], 'held_on' => $data['held_on'], 'outcome' => $data['outcome'],
                'extended_to' => $data['extended_to'] ?? null, 'notes' => $data['notes'], 'reviewer_id' => $me->id,
            ]);
            match ($data['outcome']) {
                'passed', 'failed' => $current->update(['outcome' => $data['outcome'], 'closed_on' => $data['held_on']]),
                'extended' => $current->update(['ends_on' => $data['extended_to']]),
                default => null,
            };

            return $current;
        });

        $name = $probation->user->name;

        return redirect()->route('probation.show', $probation)->with('status', match ($data['outcome']) {
            'passed' => "{$name} passed their probation.",
            'failed' => "Recorded that {$name} did not pass their probation.",
            'extended' => "Probation extended to {$probation->ends_on->format('j M Y')}.",
            default => 'Midpoint review saved.',
        });
    }

    /**
     * A finished probation takes no more reviews, and it has one midpoint review.
     */
    private function ensureOpenFor(Probation $probation, string $stage): void
    {
        if ($probation->outcome !== null) {
            throw ValidationException::withMessages(['stage' => 'This probation has already finished.'])->errorBag('review');
        }
        if ($stage === 'midpoint' && $probation->hasMidpointReview()) {
            throw ValidationException::withMessages(['stage' => 'The midpoint review is already done.'])->errorBag('review');
        }
    }
}
