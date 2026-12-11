<?php

namespace App\Http\Controllers;

use App\Models\RetentionDisposal;
use App\Models\RetentionRule;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The records retention schedule: how long each kind of record is kept,
 * reviewed yearly, with a log of what was disposed of and how.
 */
class RetentionController extends Controller
{
    public function index(Request $request): View
    {
        $category = array_key_exists((string) $request->query('category'), RetentionRule::CATEGORIES) ? (string) $request->query('category') : null;
        $rules = RetentionRule::with(['owner', 'lastDisposal'])->orderBy('record')->get();

        return view('retention.index', [
            'category' => $category,
            'groups' => $rules->when($category, fn ($rules) => $rules->where('category', $category))
                ->groupBy('category')
                ->sortBy(fn ($rows, string $key): int => array_search($key, array_keys(RetentionRule::CATEGORIES), true)),
            'ruleCount' => $rules->count(),
            'reviewsDue' => $rules->filter(fn (RetentionRule $rule): bool => $rule->isReviewDue())->count(),
            'disposalsDue' => $rules->filter(fn (RetentionRule $rule): bool => $rule->isDisposalDue())->count(),
        ]);
    }

    public function create(): View
    {
        return view('retention.form', ['rule' => new RetentionRule(['category' => 'employment', 'keep_months' => 72, 'disposal' => 'shred']), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = RetentionRule::create([...$this->validated($request), 'last_reviewed_on' => today()]);

        return redirect()->route('retention.show', $rule)->with('status', "Added {$rule->record} to the schedule.");
    }

    public function show(RetentionRule $retentionRule): View
    {
        return view('retention.show', [
            'rule' => $retentionRule->load(['owner', 'lastDisposal']),
            'disposals' => $retentionRule->disposals()->with(['witnessedBy', 'disposedBy'])->orderByDesc('disposed_on')->orderByDesc('id')->limit(100)->get(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(RetentionRule $retentionRule): View
    {
        return view('retention.form', ['rule' => $retentionRule, 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function update(Request $request, RetentionRule $retentionRule): RedirectResponse
    {
        $retentionRule->update([...$this->validated($request), 'last_reviewed_on' => today()]);

        return redirect()->route('retention.show', $retentionRule)->with('status', 'Saved and marked as reviewed today.');
    }

    /**
     * Confirms the rule is still right without changing it.
     */
    public function review(RetentionRule $retentionRule): RedirectResponse
    {
        $retentionRule->update(['last_reviewed_on' => today()]);

        return redirect()->route('retention.show', $retentionRule)->with('status', 'Marked as reviewed. Next review by '.$retentionRule->reviewDueOn()->format('j M Y').'.');
    }

    public function dispose(Request $request, RetentionRule $retentionRule): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($retentionRule->mayRecordDisposalsBy($me), 403);

        $data = $request->validateWithBag('dispose', [
            'disposed_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subYear()->toDateString()],
            'what' => ['required', 'string', 'max:300'],
            'method' => ['required', Rule::in(array_keys(RetentionRule::DISPOSALS))],
            'certificate_reference' => ['nullable', 'string', 'max:60'],
            'witnessed_by_id' => ['nullable', 'integer', Rule::exists(User::class, 'id'), Rule::notIn([$me->id])],
        ], [
            'disposed_on.before_or_equal' => 'That date hasn’t come yet.',
            'what.required' => 'Say what was disposed of, e.g. “Payroll records for 2018–19”.',
            'witnessed_by_id.not_in' => 'A witness has to be someone else.',
        ]);

        RetentionDisposal::create([...$data, 'retention_rule_id' => $retentionRule->id, 'disposed_by_id' => $me->id]);
        $next = $retentionRule->load('lastDisposal')->nextDisposalOn();

        return redirect()->route('retention.show', $retentionRule)->with('status', 'Disposal recorded.'.($next ? ' Next one due by '.$next->format('j M Y').'.' : ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'record' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(RetentionRule::CATEGORIES))],
            'keep_for' => ['required', 'integer', 'min:1', 'max:1200'],
            'keep_unit' => ['required', Rule::in(['months', 'years'])],
            'from_event' => ['required', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
            'disposal' => ['required', Rule::in(array_keys(RetentionRule::DISPOSALS))],
            'dispose_every_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], [
            'record.required' => 'Say which records, e.g. “Payroll records”.',
            'from_event.required' => 'Say when the clock starts, e.g. “the end of the tax year”.',
        ]);

        $months = (int) $data['keep_for'] * ($data['keep_unit'] === 'years' ? 12 : 1);
        if ($months > 1200) {
            throw ValidationException::withMessages(['keep_for' => 'Keep records for at most 100 years; choose “Archive permanently” for longer.']);
        }
        unset($data['keep_for'], $data['keep_unit']);

        return [...$data, 'keep_months' => $months, 'reason' => filled($data['reason'] ?? null) ? trim($data['reason']) : null];
    }
}
