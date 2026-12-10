<?php

namespace App\Http\Controllers;

use App\Models\DataRequest;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Data subject requests: logged when they arrive, the clock paused while
 * waiting for proof of identity, extended once for complex ones, and
 * closed with what was sent or why it was refused.
 */
class DataRequestController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), DataRequest::TABS) ? (string) $request->query('tab') : 'open';
        $open = DataRequest::with(['assignedTo', 'user'])->open()->orderBy('received_on')->orderBy('id')->get();

        $requests = match ($tab) {
            'open' => $open->sortBy(fn (DataRequest $dataRequest): string => $dataRequest->dueOn()?->toDateString() ?? '9999-12-31')->values(),
            'overdue' => $open->filter(fn (DataRequest $dataRequest): bool => $dataRequest->isOverdue())->values(),
            'closed' => DataRequest::with(['assignedTo', 'user'])->where('status', '!=', 'open')->orderByDesc('closed_on')->orderByDesc('id')->limit(200)->get(),
        };

        return view('data-requests.index', [
            'tab' => $tab,
            'requests' => $requests,
            'openCount' => $open->count(),
            'dueSoon' => $open->filter(fn (DataRequest $dataRequest): bool => ! $dataRequest->isOverdue() && $dataRequest->dueOn()?->lte(today()->addDays(7)))->count(),
            'overdueCount' => $open->filter(fn (DataRequest $dataRequest): bool => $dataRequest->isOverdue())->count(),
            'waitingForId' => $open->filter(fn (DataRequest $dataRequest): bool => $dataRequest->isWaitingForIdentity())->count(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(DataRequest::KINDS))],
            'requester_name' => ['required', 'string', 'max:150'],
            'requester_contact' => ['nullable', 'string', 'max:150'],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'received_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subYear()->toDateString()],
            'details' => ['required', 'string', 'max:2000'],
            'assigned_to_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], [
            'requester_name.required' => 'Say who made the request.',
            'received_on.before_or_equal' => 'That date hasn’t come yet.',
            'details.required' => 'Say what they asked for.',
        ]);

        $me = CurrentUser::get();
        $dataRequest = DataRequest::create([...$data, 'status' => 'open', 'logged_by_id' => $me->id]);
        $this->tellAssignee($dataRequest, $me);

        return redirect()->route('data-requests.show', $dataRequest)->with('status', "{$dataRequest->reference()} logged. It’s due by {$dataRequest->dueOn()->format('j M Y')}.");
    }

    public function show(DataRequest $dataRequest): View
    {
        return view('data-requests.show', [
            'dataRequest' => $dataRequest->load(['assignedTo', 'user', 'loggedBy']),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Records asking for proof of identity (which stops the clock) or
     * receiving it (which starts it again from that day).
     */
    public function identity(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validateWithBag('identity', [
            'step' => ['required', Rule::in(['requested', 'verified'])],
            'on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$dataRequest->received_on->toDateString()],
        ], [
            'on.before_or_equal' => 'That date hasn’t come yet.',
            'on.after_or_equal' => 'That’s before the request arrived.',
        ]);

        $changes = $data['step'] === 'requested'
            ? ['identity_requested_on' => $data['on'], 'identity_verified_on' => null]
            : ['identity_verified_on' => $data['on'], 'identity_requested_on' => $dataRequest->identity_requested_on ?? $data['on']];
        $this->updateWhileOpen($dataRequest, $changes);

        return redirect()->route('data-requests.show', $dataRequest)->with('status', $data['step'] === 'requested'
            ? 'Noted. The clock stops until their ID arrives.'
            : "ID checked. It’s now due by {$dataRequest->fresh()->dueOn()->format('j M Y')}.");
    }

    public function extend(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validateWithBag('extend', [
            'extension_reason' => ['required', 'string', 'max:500'],
        ], ['extension_reason.required' => 'Say why it needs longer; you have to tell them.']);
        // Checked on the request as it is now, locked, so proof of ID recorded
        // at the same moment is taken into account.
        DB::connection($dataRequest->getConnectionName())->transaction(function () use ($dataRequest, $data): void {
            $current = DataRequest::whereKey($dataRequest->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->canBeExtended(), 409, 'Only an open request still in its first month can be extended, and only once.');
            $this->updateWhileOpen($current, ['extended_on' => today()->toDateString(), 'extension_reason' => trim($data['extension_reason'])], fn ($query) => $query->whereNull('extended_on'));
        });

        return redirect()->route('data-requests.show', $dataRequest)->with('status', "Extended. It’s now due by {$dataRequest->fresh()->dueOn()->format('j M Y')}. Tell them why within the first month.");
    }

    public function assign(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validateWithBag('assign', [
            'assigned_to_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ]);

        $assignee = isset($data['assigned_to_id']) ? (int) $data['assigned_to_id'] : null;
        $this->updateWhileOpen($dataRequest, ['assigned_to_id' => $assignee]);
        if ($assignee !== $dataRequest->assigned_to_id) {
            $this->tellAssignee($dataRequest->fresh(), CurrentUser::get());
        }

        return redirect()->route('data-requests.show', $dataRequest)->with('status', 'Saved.');
    }

    public function close(Request $request, DataRequest $dataRequest): RedirectResponse
    {
        $data = $request->validateWithBag('close', [
            'status' => ['required', Rule::in(['done', 'refused', 'withdrawn'])],
            'outcome' => ['nullable', 'string', 'max:1000', 'required_unless:status,withdrawn'],
        ], ['outcome.required_unless' => 'Say what was sent or done, or why it was refused.']);

        $this->updateWhileOpen($dataRequest, ['status' => $data['status'], 'outcome' => filled($data['outcome'] ?? null) ? trim($data['outcome']) : null, 'closed_on' => today()->toDateString()]);

        return redirect()->route('data-requests.show', $dataRequest)->with('status', 'Closed as '.mb_strtolower(DataRequest::STATUSES[$data['status']]).'.');
    }

    /**
     * Saves only while the request is still open, so a request someone has
     * just closed isn't changed underneath them.
     *
     * @param  array<string, mixed>  $changes
     */
    private function updateWhileOpen(DataRequest $dataRequest, array $changes, ?callable $also = null): void
    {
        $query = DataRequest::whereKey($dataRequest->id)->where('status', 'open');
        if ($also) {
            $also($query);
        }

        abort_unless($query->update([...$changes, 'updated_at' => now()]) === 1, 409, 'This request has been closed or changed; reload the page.');
    }

    private function tellAssignee(DataRequest $dataRequest, User $me): void
    {
        if ($dataRequest->assignedTo && $dataRequest->assigned_to_id !== $me->id) {
            $due = $dataRequest->dueOn();
            $dataRequest->assignedTo->notify(new DueDateReminder(
                "{$dataRequest->reference()} is yours to answer",
                $dataRequest->kindLabel().' for '.$dataRequest->requester_name.($due ? ', due by '.$due->format('j M Y') : ''),
                route('data-requests.show', $dataRequest),
            ));
        }
    }
}
