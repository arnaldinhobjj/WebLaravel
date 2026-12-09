<?php

namespace App\Http\Controllers;

use App\Models\DseAssessment;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * DSE (workstation) self-assessments: everyone does their own once a year;
 * reviewers deal with the issues people flag.
 */
class DseController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $reviewing = $me->can('dse.edit') && $request->query('tab') === 'review';

        return view('dse.index', [
            'reviewing' => $reviewing,
            'canReview' => $me->can('dse.edit'),
            'latest' => DseAssessment::whereBelongsTo($me)->latest('completed_on')->latest('id')->first(),
            'history' => DseAssessment::whereBelongsTo($me)->latest('completed_on')->latest('id')->skip(1)->take(5)->get(),
            'awaiting' => $me->can('dse.edit') ? DseAssessment::awaitingReview()->with('user')->oldest('completed_on')->get() : collect(),
            'recentlyReviewed' => $reviewing ? DseAssessment::whereNotNull('reviewed_at')->with(['user', 'reviewedBy'])->latest('reviewed_at')->limit(10)->get() : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'answers' => ['required', 'array'],
            'answers.*' => ['required', 'in:yes,no'],
            'comments' => ['nullable', 'string', 'max:1000', Rule::requiredIf(fn (): bool => in_array('no', (array) $request->input('answers'), true))],
        ], [
            'comments.required' => 'Tell us a little about what isn’t right, so it can be sorted.',
        ]);
        $missing = array_diff(array_keys(DseAssessment::QUESTIONS), array_keys($data['answers']));
        if ($missing !== []) {
            return back()->withInput()->withErrors(['answers' => 'Answer every question.']);
        }

        $issues = array_values(array_keys(array_filter(array_intersect_key($data['answers'], DseAssessment::QUESTIONS), fn (string $answer): bool => $answer === 'no')));
        DseAssessment::create(['user_id' => CurrentUser::get()->id, 'completed_on' => today(), 'issues' => $issues, 'issue_count' => count($issues), 'comments' => $data['comments'] ?? null]);

        return redirect()->route('dse.index')->with('status', $issues === []
            ? 'Thanks — your workstation is all set. Next one due in a year.'
            : 'Thanks — '.count($issues).' '.str('issue')->plural(count($issues)).' sent for review.');
    }

    /**
     * A reviewer records what was done about the flagged issues. Only an
     * assessment still awaiting review changes.
     */
    public function review(Request $request, DseAssessment $assessment): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:500']], ['review_note.required' => 'Say what was done.']);

        $changed = DseAssessment::whereKey($assessment->id)->whereNull('reviewed_at')->update([
            'reviewed_at' => now(), 'reviewed_by_id' => CurrentUser::get()->id, 'review_note' => $data['review_note'],
        ]);

        return redirect()->route('dse.index', ['tab' => 'review'])->with('status', $changed ? "Reviewed {$assessment->user->name}’s assessment." : 'That assessment was already reviewed.');
    }
}
