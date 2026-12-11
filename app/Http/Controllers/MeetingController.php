<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\MeetingAction;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Meeting minutes and the actions agreed at them.
 */
class MeetingController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $me = CurrentUser::get();

        return view('meetings.index', [
            'meetings' => Meeting::withCount(['actions', 'actions as open_actions_count' => fn ($query) => $query->whereNull('done_at')])
                ->when($search !== '', fn ($query) => $query->whereRaw('lower(title) like ? escape \'!\'', [Like::contains(mb_strtolower($search))]))
                ->orderByDesc('held_on')->orderByDesc('id')->paginate(25)->withQueryString(),
            'myActions' => MeetingAction::open()->where('owner_id', $me->id)->with('meeting')
                ->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->get(),
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('meetings.form', ['meeting' => new Meeting(['held_on' => today()]), 'people' => $this->people(), 'attending' => [CurrentUser::get()->id]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $me = CurrentUser::get();

        $meeting = DB::connection((new Meeting)->getConnectionName())->transaction(function () use ($data, $me): Meeting {
            $meeting = Meeting::create(['title' => $data['title'], 'held_on' => $data['held_on'], 'notes' => $data['notes'] ?? null, 'user_id' => $me->id]);
            $meeting->attendees()->sync($data['attendees'] ?? []);

            return $meeting;
        });

        return redirect()->route('meetings.show', $meeting)->with('status', 'Meeting saved. Add the actions agreed below.');
    }

    public function show(Meeting $meeting): View
    {
        $meeting->load(['author', 'attendees', 'actions.owner']);

        return view('meetings.show', [
            'meeting' => $meeting,
            'canEdit' => $meeting->isEditableBy(CurrentUser::get()),
            'people' => $this->people(),
        ]);
    }

    public function edit(Meeting $meeting): View
    {
        abort_unless($meeting->isEditableBy(CurrentUser::get()), 403);

        return view('meetings.form', ['meeting' => $meeting, 'people' => $this->people(), 'attending' => $meeting->attendees()->pluck('users.id')->all()]);
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        abort_unless($meeting->isEditableBy(CurrentUser::get()), 403);
        $data = $this->validated($request);

        DB::connection($meeting->getConnectionName())->transaction(function () use ($meeting, $data): void {
            $meeting->update(['title' => $data['title'], 'held_on' => $data['held_on'], 'notes' => $data['notes'] ?? null]);
            $meeting->attendees()->sync($data['attendees'] ?? []);
        });

        return redirect()->route('meetings.show', $meeting)->with('status', 'Saved.');
    }

    public function destroy(Meeting $meeting): RedirectResponse
    {
        abort_unless($meeting->isEditableBy(CurrentUser::get()), 403);
        $meeting->delete();

        return redirect()->route('meetings.index')->with('status', "Deleted “{$meeting->title}”.");
    }

    /**
     * Add an action; its owner is told in the bell unless it is you.
     */
    public function storeAction(Request $request, Meeting $meeting): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($meeting->isEditableBy($me), 403);
        $data = $request->validateWithBag('action', [
            'description' => ['required', 'string', 'max:300'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'due_on' => ['nullable', 'date'],
        ]);

        $action = $meeting->actions()->create($data);
        if ($action->owner_id !== null && $action->owner_id !== $me->id) {
            $due = $action->due_on ? ' by '.$action->due_on->format('j M') : '';
            $action->owner->notify(new DueDateReminder("New action for you{$due}", "{$action->description} (from {$meeting->title})", route('meetings.show', $meeting, false).'#action-'.$action->id));
        }

        return redirect()->to(route('meetings.show', $meeting).'#actions')->with('status', 'Action added.');
    }

    /**
     * Tick an action done, or reopen it. Its owner or the meeting's editors can.
     */
    public function toggleAction(Meeting $meeting, MeetingAction $action): RedirectResponse
    {
        abort_unless($action->meeting_id === $meeting->id, 404);
        $me = CurrentUser::get();
        abort_unless($action->owner_id === $me->id || $meeting->isEditableBy($me), 403);

        $action->update($action->done_at === null ? ['done_at' => now(), 'done_by_id' => $me->id] : ['done_at' => null, 'done_by_id' => null]);

        return back()->with('status', $action->done_at ? 'Action done.' : 'Action reopened.');
    }

    public function destroyAction(Meeting $meeting, MeetingAction $action): RedirectResponse
    {
        abort_unless($action->meeting_id === $meeting->id, 404);
        abort_unless($meeting->isEditableBy(CurrentUser::get()), 403);
        $action->delete();

        return redirect()->to(route('meetings.show', $meeting).'#actions')->with('status', 'Action removed.');
    }

    /**
     * @return array{title: string, held_on: string, notes?: ?string, attendees?: list<int>}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'held_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:20000'],
            'attendees' => ['array'],
            'attendees.*' => ['integer', Rule::exists(User::class, 'id')],
        ], ['held_on.before_or_equal' => 'Minutes are for meetings that have happened.']);
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
