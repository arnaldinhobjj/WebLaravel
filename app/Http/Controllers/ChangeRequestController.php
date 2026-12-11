<?php

namespace App\Http\Controllers;

use App\Models\ChangeRequest;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Change requests: asked for with the risk and a way back, approved by
 * someone else (standard changes are pre-approved), and closed as done or
 * rolled back once the window has started.
 */
class ChangeRequestController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists((string) $request->query('tab'), ChangeRequest::TABS) ? (string) $request->query('tab') : 'upcoming';
        $open = ChangeRequest::with('requestedBy')->whereIn('status', ChangeRequest::OPEN)->orderBy('starts_at')->orderBy('id')->get();

        return view('changes.index', [
            'tab' => $tab,
            'changes' => match ($tab) {
                'upcoming' => $open->where('status', 'approved')->values(),
                'pending' => $open->where('status', 'pending')->values(),
                'past' => ChangeRequest::with('requestedBy')->whereNotIn('status', ChangeRequest::OPEN)->orderByDesc('starts_at')->orderByDesc('id')->limit(200)->get(),
                'mine' => ChangeRequest::with('requestedBy')->where('requested_by_id', $me->id)->orderByDesc('starts_at')->orderByDesc('id')->limit(200)->get(),
            },
            'toApprove' => $open->where('status', 'pending')->count(),
            'thisWeek' => $open->where('status', 'approved')->filter(fn (ChangeRequest $change): bool => $change->ends_at->isFuture() && $change->starts_at->lte(now()->addWeek()))->count(),
            'toClose' => $open->filter(fn (ChangeRequest $change): bool => $change->isWaitingToBeClosed())->count(),
            'rolledBack' => ChangeRequest::where('status', 'rolled_back')->where('closed_at', '>=', today()->startOfYear())->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'system' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(ChangeRequest::KINDS))],
            'risk' => ['required', Rule::in(array_keys(ChangeRequest::RISKS))],
            'description' => ['required', 'string', 'max:3000'],
            'reason' => ['required', 'string', 'max:1000'],
            'impact' => ['required', 'string', 'max:1000'],
            'rollback_plan' => ['nullable', 'string', 'max:1000', 'required_unless:kind,standard'],
            'starts_at' => ['required', 'date', 'after_or_equal:'.($request->input('kind') === 'emergency' ? now()->subDays(ChangeRequest::EMERGENCY_LOOKBACK_DAYS)->startOfDay() : now()->startOfMinute())->toDateTimeString()],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ], [
            'title.required' => 'Say what is changing, e.g. “Upgrade the firewall firmware”.',
            'system.required' => 'Say which system it touches.',
            'description.required' => 'Say what will be done.',
            'reason.required' => 'Say why it’s needed.',
            'impact.required' => 'Say what will be affected and for how long, or “nothing”.',
            'rollback_plan.required_unless' => 'Say how you’d undo it if it goes wrong.',
            'starts_at.after_or_equal' => $request->input('kind') === 'emergency' ? 'An emergency change can be logged up to '.ChangeRequest::EMERGENCY_LOOKBACK_DAYS.' days after it started.' : 'Pick a time that hasn’t passed. For something already done, log an emergency change.',
            'ends_at.after' => 'It has to end after it starts.',
        ]);

        if ($data['kind'] === 'standard' && $data['risk'] !== 'low') {
            throw ValidationException::withMessages(['risk' => 'A standard change has to be low risk; make it a normal change instead.']);
        }

        $me = CurrentUser::get();
        $standard = $data['kind'] === 'standard';
        $change = ChangeRequest::create([
            ...$data,
            'starts_at' => Carbon::parse($data['starts_at']),
            'ends_at' => Carbon::parse($data['ends_at']),
            'rollback_plan' => filled($data['rollback_plan'] ?? null) ? trim($data['rollback_plan']) : null,
            'requested_by_id' => $me->id,
            'status' => $standard ? 'approved' : 'pending',
            'decided_at' => $standard ? now() : null,
        ]);

        if (! $standard) {
            $approvers = User::with(['tags', 'department.tags'])->get()
                ->filter(fn (User $user): bool => $user->id !== $me->id && $user->hasPermission('changes.manage'))->values();
            Notification::send($approvers, new DueDateReminder(
                ($change->kind === 'emergency' ? 'Emergency change ' : '')."{$change->reference()} needs approval",
                "{$change->title} ({$change->system}), {$change->window()}. Risk: ".mb_strtolower($change->riskLabel()).'.',
                route('changes.show', $change),
            ));
        }

        $clashes = $change->clashes()->count();

        return redirect()->route('changes.show', $change)->with('status', ($standard ? "{$change->reference()} is pre-approved as a standard change." : "{$change->reference()} sent for approval.")
            .match (true) {
                $clashes === 1 => ' Another change is planned at the same time.',
                $clashes > 1 => " {$clashes} other changes are planned at the same time.",
                default => '',
            });
    }

    public function show(ChangeRequest $changeRequest): View
    {
        return view('changes.show', [
            'change' => $changeRequest->load(['requestedBy', 'decidedBy']),
            'clashes' => $changeRequest->isOpen() ? $changeRequest->clashes() : collect(),
        ]);
    }

    public function approve(Request $request, ChangeRequest $changeRequest): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($changeRequest->requested_by_id === $me->id, 403, 'Someone else has to approve your change.');
        $data = $request->validateWithBag('decide', ['decision_note' => ['nullable', 'string', 'max:1000']]);

        $this->decide($changeRequest, $me, 'approved', $data['decision_note'] ?? null);

        return redirect()->route('changes.show', $changeRequest)->with('status', "{$changeRequest->reference()} approved.");
    }

    public function reject(Request $request, ChangeRequest $changeRequest): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($changeRequest->requested_by_id === $me->id, 403, 'Withdraw your own change instead.');
        $data = $request->validateWithBag('decide', [
            'decision_note' => ['required', 'string', 'max:1000'],
        ], ['decision_note.required' => 'Say why, so they can try again.']);

        $this->decide($changeRequest, $me, 'rejected', $data['decision_note']);

        return redirect()->route('changes.show', $changeRequest)->with('status', "{$changeRequest->reference()} rejected.");
    }

    /**
     * Says how it went once the window has started: done, or rolled back
     * (which needs a note on what happened).
     */
    public function close(Request $request, ChangeRequest $changeRequest): RedirectResponse
    {
        abort_unless($changeRequest->mayBeClosedBy(CurrentUser::get()), 403);
        $data = $request->validateWithBag('close', [
            'outcome' => ['required', Rule::in(['done', 'rolled_back'])],
            'outcome_note' => ['nullable', 'string', 'max:1000', 'required_if:outcome,rolled_back'],
        ], ['outcome_note.required_if' => 'Say what went wrong and what state it was left in.']);

        if ($changeRequest->starts_at->isFuture()) {
            throw ValidationException::withMessages(['outcome' => 'It hasn’t started yet. Cancel it instead if it isn’t going ahead.'])->errorBag('close');
        }

        $this->transition($changeRequest, ['approved'], ['status' => $data['outcome'], 'closed_at' => now(), 'outcome_note' => filled($data['outcome_note'] ?? null) ? trim($data['outcome_note']) : null]);

        return redirect()->route('changes.show', $changeRequest)->with('status', $data['outcome'] === 'done' ? 'Closed as done.' : 'Closed as rolled back.');
    }

    public function cancel(Request $request, ChangeRequest $changeRequest): RedirectResponse
    {
        abort_unless($changeRequest->mayBeClosedBy(CurrentUser::get()), 403);
        $data = $request->validateWithBag('cancel', ['outcome_note' => ['nullable', 'string', 'max:1000']]);

        $this->transition($changeRequest, ChangeRequest::OPEN, ['status' => 'cancelled', 'closed_at' => now(), 'outcome_note' => filled($data['outcome_note'] ?? null) ? trim($data['outcome_note']) : null]);

        return redirect()->route('changes.show', $changeRequest)->with('status', "{$changeRequest->reference()} cancelled.");
    }

    private function decide(ChangeRequest $change, User $me, string $status, ?string $note): void
    {
        $this->transition($change, ['pending'], ['status' => $status, 'decided_by_id' => $me->id, 'decided_at' => now(), 'decision_note' => filled($note) ? trim($note) : null]);

        $change->requestedBy?->notify(new DueDateReminder(
            "{$change->reference()} ".($status === 'approved' ? 'approved' : 'rejected'),
            "{$change->title}, {$change->window()}. ".($status === 'approved' ? 'It can go ahead.' : 'Reason: '.trim((string) $note)),
            route('changes.show', $change),
        ));
    }

    /**
     * Saves only while the change is still in one of the given statuses.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function transition(ChangeRequest $change, array $from, array $changes): void
    {
        $attributes = $change->newInstance()->forceFill($changes)->getAttributes();
        $saved = ChangeRequest::whereKey($change->id)->whereIn('status', $from)->update([...$attributes, 'updated_at' => now()]);
        abort_unless($saved === 1, 409, 'Someone else has just changed this request; reload the page.');
        $change->forceFill($changes)->syncOriginal();
    }
}
