<?php

namespace App\Http\Controllers;

use App\Models\CctvRequest;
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
 * CCTV footage requests: asking to view or copy footage, a manager
 * deciding, releasing it to someone, and deleting the copy when it is no
 * longer needed. Footage is personal data, so people only see their own
 * requests unless they manage CCTV.
 */
class CctvController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = (string) $request->query('tab');
        $tab = array_key_exists($tab, CctvRequest::TABS) ? $tab : 'open';

        return view('cctv.index', [
            'requests' => CctvRequest::with('requestedBy')->visibleTo($me)->inTab($tab)->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'tab' => $tab,
            'waiting' => CctvRequest::visibleTo($me)->where('status', 'pending')->count(),
            'keptTooLong' => CctvRequest::visibleTo($me)->where('status', 'released')->whereDate('keep_until', '<', today())->count(),
        ]);
    }

    public function create(): View
    {
        return view('cctv.form', ['oldest' => now()->subDays(CctvRequest::RECORDER_DAYS)]);
    }

    /**
     * Asks for footage. The recorder only keeps a month, so footage older
     * than that can't be asked for; the managers get a bell.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(CctvRequest::REASONS))],
            'requester_name' => ['nullable', 'string', 'max:120', Rule::requiredIf(in_array($request->input('reason'), ['police', 'subject_access', 'insurance'], true))],
            'cameras' => ['required', 'string', 'max:200'],
            'footage_from' => ['required', 'date', 'before:footage_to'],
            'footage_to' => ['required', 'date', 'before_or_equal:now'],
            'details' => ['required', 'string', 'max:1000'],
        ], [
            'requester_name.required' => 'Say who is asking: the police force, the person the footage is of, or the insurer.',
            'footage_from.before' => 'The footage has to start before it ends.',
            'footage_to.before_or_equal' => 'That footage hasn’t been recorded yet.',
        ]);
        $from = Carbon::parse($data['footage_from']);
        $to = Carbon::parse($data['footage_to']);
        if ($from->lt(now()->subDays(CctvRequest::RECORDER_DAYS))) {
            throw ValidationException::withMessages(['footage_from' => 'The recorder only keeps '.CctvRequest::RECORDER_DAYS.' days, so footage from before '.now()->subDays(CctvRequest::RECORDER_DAYS)->format('j M H:i').' has been overwritten.']);
        }
        if ($from->diffInHours($to) > CctvRequest::MAX_SPAN_HOURS) {
            throw ValidationException::withMessages(['footage_to' => 'Ask for at most '.CctvRequest::MAX_SPAN_HOURS.' hours of footage at a time.']);
        }

        $me = CurrentUser::get();
        $cctv = CctvRequest::create([
            'requested_by_id' => $me->id,
            'requester_name' => filled($data['requester_name'] ?? null) ? trim($data['requester_name']) : null,
            'reason' => $data['reason'],
            'cameras' => trim($data['cameras']),
            'footage_from' => $from,
            'footage_to' => $to,
            'details' => trim($data['details']),
            'status' => 'pending',
        ]);

        Notification::send(
            User::whoCan('cctv.manage')->reject(fn (User $user): bool => $user->id === $me->id),
            new DueDateReminder("CCTV request: {$cctv->reasonLabel()}", "{$cctv->cameras}, {$from->format('j M H:i')}. Asked by {$me->name}.", route('cctv.show', $cctv, false)),
        );

        return redirect()->route('cctv.show', $cctv)->with('status', 'Sent. Whoever manages CCTV will decide; footage is overwritten after '.CctvRequest::RECORDER_DAYS.' days, so they’ll save it first.');
    }

    public function show(CctvRequest $cctvRequest): View
    {
        abort_unless($cctvRequest->isVisibleTo(CurrentUser::get()), 404);

        return view('cctv.show', ['cctv' => $cctvRequest->load(['requestedBy', 'decidedBy'])]);
    }

    public function decide(Request $request, CctvRequest $cctvRequest): RedirectResponse
    {
        abort_unless($cctvRequest->status === 'pending', 409, 'This request has already been decided.');
        $data = $request->validateWithBag('decision', [
            'decision' => ['required', Rule::in(['approved', 'refused'])],
            'decision_note' => ['nullable', 'string', 'max:500', 'required_if:decision,refused'],
        ], ['decision_note.required_if' => 'Say why, so whoever asked knows where they stand.']);

        $this->moveOn($cctvRequest, 'pending', ['status' => $data['decision'], 'decision_note' => $data['decision_note'] ?? null, 'decided_by_id' => CurrentUser::get()->id, 'decided_at' => now()]);
        $cctvRequest->requestedBy?->notify(new DueDateReminder(
            'CCTV request '.($data['decision'] === 'approved' ? 'approved' : 'refused'),
            $cctvRequest->cameras.', '.$cctvRequest->footage_from->format('j M H:i').($cctvRequest->decision_note ? ': '.$cctvRequest->decision_note : '.'),
            route('cctv.show', $cctvRequest, false),
        ));

        return redirect()->route('cctv.show', $cctvRequest)->with('status', $data['decision'] === 'approved' ? 'Approved. Save the footage before it is overwritten, then record who it went to.' : 'Refused.');
    }

    /**
     * Records who the footage went to and how. A copy is kept until a date,
     * after which it should be deleted; footage only viewed on site leaves
     * no copy behind.
     */
    public function release(Request $request, CctvRequest $cctvRequest): RedirectResponse
    {
        abort_unless($cctvRequest->status === 'approved', 409, 'Only approved requests can be released.');
        $data = $request->validateWithBag('release', [
            'released_to' => ['required', 'string', 'max:120'],
            'release_method' => ['required', Rule::in(array_keys(CctvRequest::METHODS))],
            'keep_until' => ['nullable', 'date', 'after:today', Rule::requiredIf($request->input('release_method') !== 'viewed')],
        ], ['keep_until.required' => 'Say until when the copy is kept, so it gets deleted.']);
        $viewedOnly = $data['release_method'] === 'viewed';

        $this->moveOn($cctvRequest, 'approved', [
            'released_to' => trim($data['released_to']),
            'release_method' => $data['release_method'],
            'released_at' => now(),
            'keep_until' => $viewedOnly ? null : $data['keep_until'],
            'status' => $viewedOnly ? 'closed' : 'released',
            'copy_deleted_at' => $viewedOnly ? now() : null,
        ]);

        return redirect()->route('cctv.show', $cctvRequest)->with('status', $viewedOnly ? 'Recorded. No copy was made, so the request is closed.' : 'Recorded. You’ll be reminded to delete the copy after '.$cctvRequest->keep_until->format('j M Y').'.');
    }

    public function deleteCopy(CctvRequest $cctvRequest): RedirectResponse
    {
        abort_unless($cctvRequest->status === 'released', 409, 'There is no copy held for this request.');
        $this->moveOn($cctvRequest, 'released', ['status' => 'closed', 'copy_deleted_at' => now()]);

        return redirect()->route('cctv.show', $cctvRequest)->with('status', 'Recorded that the copy was deleted.');
    }

    /**
     * Saves the changes only while the request is still where this person
     * saw it, so two people deciding or releasing at once can't overwrite
     * each other, then reloads it with what was saved.
     *
     * @param  array<string, mixed>  $changes
     */
    private function moveOn(CctvRequest $cctvRequest, string $from, array $changes): void
    {
        $changed = CctvRequest::whereKey($cctvRequest->id)->where('status', $from)->update([...$changes, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Someone else has just changed this request; reload the page.');
        $cctvRequest->refresh();
    }
}
