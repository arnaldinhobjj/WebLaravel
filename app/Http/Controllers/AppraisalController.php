<?php

namespace App\Http\Controllers;

use App\Models\OneToOne;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * One-to-ones and yearly appraisals. Managers write them up for the people
 * who report to them; the person can add their own notes; HR see everyone.
 */
class AppraisalController extends Controller
{
    public const TABS = ['team' => 'My team', 'all' => 'Everyone'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $seesAll = $me->can('appraisals.view_all');
        $tab = $request->query('tab');
        $tab = $tab === 'all' && $seesAll ? 'all' : 'team';

        $people = User::with(['manager', 'lastAppraisal', 'lastOneToOne', 'lastMeeting'])
            ->when($tab === 'team', fn ($query) => $query->where('manager_id', $me->id))
            ->orderBy('name')->get(['id', 'name', 'job_title', 'started_on', 'manager_id']);
        $order = ['overdue' => 0, 'due' => 1, 'unknown' => 2, 'ok' => 3];
        $people = $people->sortBy(fn (User $person): string => $order[OneToOne::appraisalStatus($person)].(OneToOne::appraisalDueOn($person)?->format('Ymd') ?? '').$person->name)->values();

        return view('appraisals.index', [
            'tab' => $tab,
            'seesAll' => $seesAll,
            'people' => $people,
            'appraisalsOverdue' => $people->filter(fn (User $person): bool => OneToOne::appraisalStatus($person) === 'overdue')->count(),
            'oneToOnesOverdue' => $people->filter(fn (User $person): bool => OneToOne::oneToOneStatus($person) === 'overdue')->count(),
        ]);
    }

    public function show(User $person): View
    {
        $me = CurrentUser::get();
        abort_unless(OneToOne::personIsVisibleTo($person, $me), 404);

        return view('appraisals.show', [
            'person' => $person->load(['manager', 'lastAppraisal', 'lastOneToOne', 'lastMeeting']),
            'meetings' => OneToOne::whereBelongsTo($person)->with('manager')->orderByDesc('held_on')->orderByDesc('id')->get(),
            'mayRecord' => OneToOne::mayBeRecordedFor($person, $me),
            'isMe' => $person->id === $me->id,
        ]);
    }

    public function store(Request $request, User $person): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless(OneToOne::personIsVisibleTo($person, $me), 404);
        abort_unless(OneToOne::mayBeRecordedFor($person, $me), 403);

        $isAppraisal = $request->input('kind') === 'appraisal';
        $data = $request->validateWithBag('meeting', [
            'kind' => ['required', Rule::in(array_keys(OneToOne::KINDS))],
            'held_on' => ['required', 'date', 'before_or_equal:today'],
            'rating' => ['nullable', Rule::requiredIf($isAppraisal), Rule::prohibitedIf(! $isAppraisal), Rule::in(array_keys(OneToOne::RATINGS))],
            'manager_notes' => ['required', 'string', 'max:5000'],
            'next_on' => ['nullable', 'date', 'after:held_on'],
        ], [
            'held_on.before_or_equal' => 'Write it up after the meeting, not before.',
            'rating.required' => 'Give an overall rating for the appraisal.',
            'rating.prohibited' => 'Only appraisals have a rating.',
            'manager_notes.required' => 'Write down what you talked about and agreed.',
            'next_on.after' => 'The next one has to be after this one.',
        ]);

        $meeting = OneToOne::create([
            'user_id' => $person->id, 'manager_id' => $me->id, 'kind' => $data['kind'], 'held_on' => $data['held_on'],
            'rating' => $data['rating'] ?? null, 'manager_notes' => $data['manager_notes'], 'next_on' => $data['next_on'] ?? null,
        ]);

        return redirect()->route('appraisals.show', $person)->with('status', $meeting->kind === 'appraisal'
            ? 'Appraisal saved. The next one is due '.OneToOne::appraisalDueOn($person->load('lastAppraisal'))->format('j M Y').'.'
            : ($meeting->next_on ? "One-to-one saved. Next one {$meeting->next_on->format('j M Y')}." : 'One-to-one saved.'));
    }

    /**
     * The person adds or changes their own notes on a meeting about them.
     */
    public function updateReportNotes(Request $request, OneToOne $meeting): RedirectResponse
    {
        abort_unless($meeting->user_id === CurrentUser::get()->id, 403);
        $data = $request->validateWithBag('notes'.$meeting->id, ['report_notes' => ['nullable', 'string', 'max:5000']]);

        $notes = trim((string) ($data['report_notes'] ?? ''));
        $meeting->update(['report_notes' => $notes === '' ? null : $notes, 'report_notes_at' => $notes === '' ? null : now()]);

        return redirect()->route('appraisals.show', $meeting->user_id)->with('status', $notes === '' ? 'Your notes were removed.' : 'Your notes were saved.');
    }
}
