<?php

namespace App\Http\Controllers;

use App\Models\Complaint;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Complaints: logged as they arrive, acknowledged within two working days,
 * answered within twenty with an outcome, and escalated (reopened with a
 * fresh deadline) when the complainant isn't satisfied.
 */
class ComplaintController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), Complaint::TABS) ? (string) $request->query('tab') : 'open';
        $open = Complaint::with('owner')->open()->orderBy('received_on')->orderBy('id')->get();
        $thisYear = Complaint::where('status', 'resolved')->whereDate('resolved_on', '>=', today()->startOfYear())->get(['id', 'outcome']);

        return view('complaints.index', [
            'tab' => $tab,
            'complaints' => match ($tab) {
                'open' => $open->sortBy(fn (Complaint $complaint): string => $complaint->respondBy()->toDateString())->values(),
                'overdue' => $open->filter(fn (Complaint $complaint): bool => $complaint->isOverdue())->values(),
                'resolved' => Complaint::with('owner')->where('status', 'resolved')->orderByDesc('resolved_on')->orderByDesc('id')->limit(200)->get(),
            },
            'openCount' => $open->count(),
            'toAcknowledge' => $open->whereNull('acknowledged_on')->count(),
            'overdueCount' => $open->filter(fn (Complaint $complaint): bool => $complaint->isOverdue())->count(),
            'resolvedThisYear' => $thisYear->count(),
            'upheldThisYear' => $thisYear->whereIn('outcome', ['upheld', 'partly'])->count(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'complainant' => ['required', 'string', 'max:150'],
            'contact' => ['nullable', 'string', 'max:150'],
            'received_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subYear()->toDateString()],
            'channel' => ['required', Rule::in(array_keys(Complaint::CHANNELS))],
            'category' => ['required', Rule::in(array_keys(Complaint::CATEGORIES))],
            'summary' => ['required', 'string', 'max:150'],
            'details' => ['required', 'string', 'max:3000'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], [
            'complainant.required' => 'Say who complained.',
            'received_on.before_or_equal' => 'That date hasn’t come yet.',
            'summary.required' => 'Give it a short title.',
            'details.required' => 'Say what they’re unhappy about.',
        ]);

        $me = CurrentUser::get();
        $complaint = Complaint::create([...$data, 'status' => 'open', 'logged_by_id' => $me->id]);
        $this->tellOwner($complaint, $me);

        return redirect()->route('complaints.show', $complaint)->with('status', "{$complaint->reference()} logged. Acknowledge it by {$complaint->acknowledgeBy()->format('D j M')} and answer by {$complaint->respondBy()->format('D j M')}.");
    }

    public function show(Complaint $complaint): View
    {
        return view('complaints.show', [
            'complaint' => $complaint->load(['owner', 'loggedBy']),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function acknowledge(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validateWithBag('acknowledge', [
            'acknowledged_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$complaint->received_on->toDateString()],
        ], [
            'acknowledged_on.before_or_equal' => 'That date hasn’t come yet.',
            'acknowledged_on.after_or_equal' => 'That’s before it arrived.',
        ]);

        $this->updateWhile($complaint, ['open', 'escalated'], ['acknowledged_on' => $data['acknowledged_on']]);

        return redirect()->route('complaints.show', $complaint)->with('status', 'Acknowledgement recorded.');
    }

    public function assign(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validateWithBag('assign', ['owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')]]);
        $owner = isset($data['owner_id']) ? (int) $data['owner_id'] : null;

        $this->updateWhile($complaint, ['open', 'escalated'], ['owner_id' => $owner]);
        if ($owner !== $complaint->getOriginal('owner_id')) {
            $this->tellOwner($complaint->fresh(), CurrentUser::get());
        }

        return redirect()->route('complaints.show', $complaint)->with('status', 'Saved.');
    }

    public function resolve(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validateWithBag('resolve', [
            'outcome' => ['required', Rule::in(array_keys(Complaint::OUTCOMES))],
            'response' => ['required', 'string', 'max:3000'],
            'remedy' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], [
            'response.required' => 'Say what you told them and what you’re doing about it.',
            'remedy.regex' => 'Give an amount in pounds, e.g. 25 or 49.99.',
        ]);

        // Answering counts as acknowledging it, but only when nobody has
        // recorded an acknowledgement, even one saved at the same moment.
        DB::connection($complaint->getConnectionName())->transaction(function () use ($complaint, $data): void {
            Complaint::whereKey($complaint->id)->whereIn('status', ['open', 'escalated'])->whereNull('acknowledged_on')
                ->update(['acknowledged_on' => today()->toDateString(), 'updated_at' => now()]);
            $this->updateWhile($complaint, ['open', 'escalated'], [
                'status' => 'resolved',
                'outcome' => $data['outcome'],
                'response' => trim($data['response']),
                'remedy_cents' => filled($data['remedy'] ?? null) ? PurchaseOrder::parseCents($data['remedy']) : null,
                'resolved_on' => today()->toDateString(),
            ]);
        });

        return redirect()->route('complaints.show', $complaint)->with('status', 'Resolved as '.mb_strtolower(Complaint::OUTCOMES[$data['outcome']]).'.');
    }

    /**
     * Reopens a resolved complaint the complainant isn't satisfied with,
     * with twenty more working days to answer.
     */
    public function escalate(Request $request, Complaint $complaint): RedirectResponse
    {
        $data = $request->validateWithBag('escalate', [
            'escalation_note' => ['required', 'string', 'max:1000'],
        ], ['escalation_note.required' => 'Say why they’re not satisfied.']);

        $this->updateWhile($complaint, ['resolved'], ['status' => 'escalated', 'escalated_on' => today()->toDateString(), 'escalation_note' => trim($data['escalation_note']), 'resolved_on' => null]);

        return redirect()->route('complaints.show', $complaint)->with('status', 'Escalated. Answer again by '.$complaint->fresh()->respondBy()->format('D j M').'.');
    }

    /**
     * Saves only while the complaint is still in one of the given statuses.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function updateWhile(Complaint $complaint, array $from, array $changes): void
    {
        $changed = Complaint::whereKey($complaint->id)->whereIn('status', $from)->update([...$changes, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Someone else has just changed this complaint; reload the page.');
    }

    private function tellOwner(Complaint $complaint, User $me): void
    {
        if ($complaint->owner && $complaint->owner_id !== $me->id) {
            $complaint->owner->notify(new DueDateReminder(
                "Complaint {$complaint->reference()} is yours",
                "{$complaint->summary} ({$complaint->complainant}). Answer by {$complaint->respondBy()->format('D j M')}.",
                route('complaints.show', $complaint),
            ));
        }
    }
}
