<?php

namespace App\Http\Controllers;

use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Internal audits: the programme of planned audits, each recorded with a
 * summary and findings, and the findings followed until they're closed.
 */
class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), Audit::TABS) ? (string) $request->query('tab') : 'planned';
        $openFindings = AuditFinding::with(['audit', 'owner'])->open()->get();
        $year = Audit::whereIn('status', ['planned', 'done'])->whereDate('planned_on', '>=', today()->startOfYear())->whereDate('planned_on', '<=', today()->endOfYear())->get(['id', 'status']);

        return view('audits.index', [
            'tab' => $tab,
            'audits' => match ($tab) {
                'planned' => Audit::with('leadAuditor')->where('status', 'planned')->orderBy('planned_on')->get(),
                'done' => Audit::with('leadAuditor')->withCount(['findings', 'findings as open_findings_count' => fn ($query) => $query->whereNull('closed_on')])
                    ->where('status', 'done')->orderByDesc('done_on')->limit(200)->get(),
                'findings' => collect(),
            },
            'findings' => $tab === 'findings'
                ? $openFindings->sortBy(fn (AuditFinding $finding): string => ($finding->due_on?->toDateString() ?? '9999-12-31').'-'.$finding->id)->values()
                : collect(),
            'plannedThisYear' => $year->count(),
            'doneThisYear' => $year->where('status', 'done')->count(),
            'openFindings' => $openFindings->count(),
            'overdueFindings' => $openFindings->filter(fn (AuditFinding $finding): bool => $finding->isOverdue())->count(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'standard' => ['nullable', 'string', 'max:100'],
            'scope' => ['nullable', 'string', 'max:1000'],
            'lead_auditor_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'planned_on' => ['required', 'date', 'after_or_equal:'.today()->subYear()->toDateString()],
        ], ['title.required' => 'Say what’s being audited, e.g. “Goods-in and receiving”.']);

        $audit = Audit::create([...$data, 'status' => 'planned']);

        return redirect()->route('audits.show', $audit)->with('status', "Planned for {$audit->planned_on->format('j M Y')}.");
    }

    public function show(Audit $audit): View
    {
        return view('audits.show', [
            'audit' => $audit->load('leadAuditor'),
            'findings' => $audit->findings()->with(['owner', 'closedBy'])->orderByRaw('case when closed_on is null then 0 else 1 end')->orderBy('id')->get(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Records that the audit happened, with its summary.
     */
    public function complete(Request $request, Audit $audit): RedirectResponse
    {
        $data = $request->validateWithBag('complete', [
            'done_on' => ['required', 'date', 'before_or_equal:today'],
            'summary' => ['required', 'string', 'max:2000'],
        ], [
            'done_on.before_or_equal' => 'That date hasn’t come yet.',
            'summary.required' => 'Sum up what was looked at and how it went.',
        ]);

        $this->updateWhilePlanned($audit, ['status' => 'done', 'done_on' => $data['done_on'], 'summary' => trim($data['summary'])]);

        return redirect()->route('audits.show', $audit)->with('status', 'Recorded as done. Add what it found below.');
    }

    public function cancel(Audit $audit): RedirectResponse
    {
        $this->updateWhilePlanned($audit, ['status' => 'cancelled']);

        return redirect()->route('audits.index')->with('status', "{$audit->title} cancelled.");
    }

    public function addFinding(Request $request, Audit $audit): RedirectResponse
    {
        abort_if($audit->status === 'cancelled', 409, 'This audit was cancelled.');
        $data = $request->validateWithBag('finding', [
            'kind' => ['required', Rule::in(array_keys(AuditFinding::KINDS))],
            'description' => ['required', 'string', 'max:1000'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id'), Rule::requiredIf(in_array($request->input('kind'), AuditFinding::NONCONFORMITIES, true))],
            'due_on' => ['nullable', 'date', 'after_or_equal:today', Rule::requiredIf(in_array($request->input('kind'), AuditFinding::NONCONFORMITIES, true))],
        ], [
            'description.required' => 'Say what was found.',
            'owner_id.required' => 'A nonconformity needs someone to put it right.',
            'due_on.required' => 'A nonconformity needs a date to be put right by.',
            'due_on.after_or_equal' => 'That date has passed.',
        ]);

        $finding = $audit->findings()->create($data);
        if ($finding->owner && $finding->owner_id !== CurrentUser::get()->id) {
            $finding->owner->notify(new DueDateReminder(
                "Audit finding for you: {$finding->kindLabel()}",
                "{$audit->title}: ".str($finding->description)->limit(120).($finding->due_on ? ' Put it right by '.$finding->due_on->format('j M Y').'.' : ''),
                route('audits.show', $audit),
            ));
        }

        return redirect()->route('audits.show', $audit)->with('status', 'Finding added.');
    }

    public function closeFinding(Request $request, Audit $audit, AuditFinding $finding): RedirectResponse
    {
        abort_unless($finding->audit_id === $audit->id, 404);
        $me = CurrentUser::get();
        abort_unless($finding->mayBeClosedBy($me), $finding->isOpen() ? 403 : 409);

        $data = $request->validateWithBag('close'.$finding->id, [
            'closure_note' => ['required', 'string', 'max:500'],
        ], ['closure_note.required' => 'Say what was done to put it right.']);

        $changed = AuditFinding::whereKey($finding->id)->whereNull('closed_on')
            ->update(['closed_on' => today()->toDateString(), 'closure_note' => trim($data['closure_note']), 'closed_by_id' => $me->id, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Someone has already closed this finding; reload the page.');

        return redirect()->route('audits.show', $audit)->with('status', 'Finding closed.');
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function updateWhilePlanned(Audit $audit, array $changes): void
    {
        $changed = Audit::whereKey($audit->id)->where('status', 'planned')->update([...$changes, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'This audit has already been recorded or cancelled; reload the page.');
    }
}
