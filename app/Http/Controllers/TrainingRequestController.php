<?php

namespace App\Http\Controllers;

use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Training requests: anyone asks, their manager decides, a training
 * administrator books the approved ones and records them once attended.
 */
class TrainingRequestController extends Controller
{
    public const TABS = ['mine' => 'Mine', 'team' => 'My team', 'all' => 'Everyone'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $managesAll = $me->can('training_requests.manage');
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) && ($tab !== 'all' || $managesAll) ? $tab : 'mine';

        $order = ['pending' => 0, 'approved' => 1, 'booked' => 2, 'done' => 3, 'declined' => 4, 'cancelled' => 5];
        $requests = TrainingRequest::with(['user:id,name,manager_id', 'course:id,name'])
            ->when($tab === 'mine', fn (Builder $query) => $query->where('user_id', $me->id))
            ->when($tab === 'team', fn (Builder $query) => $query->whereHas('user', fn (Builder $person) => $person->where('manager_id', $me->id)))
            ->latest('id')->limit(300)->get()
            ->sortBy(fn (TrainingRequest $request): int => $order[$request->status] ?? 9)->values();

        return view('training-requests.index', [
            'tab' => $tab,
            'managesAll' => $managesAll,
            'hasReports' => $me->reports()->exists(),
            'requests' => $requests,
            'courses' => TrainingCourse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('request', [
            'training_course_id' => ['nullable', 'integer', Rule::exists(TrainingCourse::class, 'id')],
            'title' => ['nullable', 'string', 'max:150', 'required_without:training_course_id'],
            'provider' => ['nullable', 'string', 'max:120'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'wanted_by' => ['nullable', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:2000'],
        ], [
            'title.required_without' => 'Pick a course or say what the training is.',
            'wanted_by.after_or_equal' => 'That date has passed.',
            'reason.required' => 'Say how it helps you in your job.',
        ]);

        $me = CurrentUser::get();
        $trainingRequest = TrainingRequest::create([...$data, 'user_id' => $me->id, 'title' => isset($data['training_course_id']) ? null : $data['title'], 'status' => 'pending']);

        return redirect()->route('training-requests.show', $trainingRequest)->with('status', $me->manager
            ? "Request sent to {$me->manager->name} to decide."
            : 'Request sent. You have no manager set, so a training administrator will decide.');
    }

    public function show(TrainingRequest $trainingRequest): View
    {
        $me = CurrentUser::get();
        abort_unless($trainingRequest->isVisibleTo($me), 404);

        return view('training-requests.show', [
            'trainingRequest' => $trainingRequest->load(['user.manager', 'course', 'decidedBy', 'bookedBy']),
            'mayDecide' => $trainingRequest->mayBeDecidedBy($me),
            'managesAll' => $me->can('training_requests.manage'),
            'isMine' => $trainingRequest->user_id === $me->id,
        ]);
    }

    public function decide(Request $request, TrainingRequest $trainingRequest): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($trainingRequest->isVisibleTo($me), 404);
        abort_unless($trainingRequest->mayBeDecidedBy($me), 403);

        $data = $request->validateWithBag('decision', [
            'decision' => ['required', Rule::in(['approved', 'declined'])],
            'decision_note' => ['nullable', 'string', 'max:500', 'required_if:decision,declined'],
        ], ['decision_note.required_if' => 'Say why, so they know where they stand.']);

        $this->transition($trainingRequest, ['pending'], ['status' => $data['decision'], 'decision_note' => $data['decision_note'] ?? null, 'decided_by_id' => $me->id, 'decided_at' => now()]);

        return redirect()->route('training-requests.show', $trainingRequest)->with('status', $data['decision'] === 'approved'
            ? 'Approved. A training administrator will book it.'
            : 'Declined.');
    }

    public function book(Request $request, TrainingRequest $trainingRequest): RedirectResponse
    {
        abort_unless($trainingRequest->status === 'approved', 409, 'Only approved requests can be booked.');
        $data = $request->validateWithBag('booking', [
            'booked_on' => ['required', 'date'],
            'provider' => ['nullable', 'string', 'max:120'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $this->transition($trainingRequest, ['approved'], [...$data, 'status' => 'booked', 'booked_by_id' => CurrentUser::get()->id]);

        return redirect()->route('training-requests.show', $trainingRequest)->with('status', "Booked for {$trainingRequest->booked_on->format('j M Y')}.");
    }

    /**
     * Marks a booked request as attended. When it's for a course on the
     * training matrix, records the completion there too.
     */
    public function complete(TrainingRequest $trainingRequest): RedirectResponse
    {
        abort_unless($trainingRequest->status === 'booked', 409, 'Only booked training can be marked as attended.');
        if ($trainingRequest->booked_on->isFuture()) {
            throw ValidationException::withMessages(['booked_on' => 'It hasn’t happened yet.'])->errorBag('booking');
        }

        DB::connection($trainingRequest->getConnectionName())->transaction(function () use ($trainingRequest): void {
            $this->transition($trainingRequest, ['booked'], ['status' => 'done']);
            $record = $trainingRequest->course ? TrainingRecord::create([
                'user_id' => $trainingRequest->user_id,
                'training_course_id' => $trainingRequest->training_course_id,
                'completed_on' => $trainingRequest->booked_on,
                'expires_on' => $trainingRequest->course->expiryFor(Carbon::parse($trainingRequest->booked_on)),
                'note' => 'From a training request',
                'recorded_by_id' => CurrentUser::get()->id,
            ]) : null;
            if ($record) {
                $trainingRequest->update(['training_record_id' => $record->id]);
            }
        });

        return redirect()->route('training-requests.show', $trainingRequest)->with('status', $trainingRequest->course
            ? 'Marked as attended and added to their training record.'
            : 'Marked as attended.');
    }

    public function cancel(TrainingRequest $trainingRequest): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($trainingRequest->isVisibleTo($me), 404);
        abort_unless($trainingRequest->user_id === $me->id || $me->can('training_requests.manage'), 403);
        abort_unless(in_array($trainingRequest->status, ['pending', 'approved', 'booked'], true), 409, 'This request is already closed.');

        $this->transition($trainingRequest, ['pending', 'approved', 'booked'], ['status' => 'cancelled']);

        return redirect()->route('training-requests.show', $trainingRequest)->with('status', 'Request cancelled.');
    }

    /**
     * Moves the request on only if it's still in one of the statuses it was
     * loaded in, so two people acting at once can't overwrite each other.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function transition(TrainingRequest $trainingRequest, array $from, array $changes): void
    {
        $attributes = $trainingRequest->newInstance()->forceFill($changes)->getAttributes();
        $changed = TrainingRequest::whereKey($trainingRequest->id)->whereIn('status', $from)
            ->update([...$attributes, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Someone else has just changed this request; reload the page.');

        $trainingRequest->forceFill($changes)->syncOriginal();
    }
}
