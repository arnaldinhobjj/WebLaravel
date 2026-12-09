<?php

namespace App\Http\Controllers;

use App\Models\OnboardingChecklist;
use App\Models\OnboardingItem;
use App\Models\OnboardingTask;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * New starter checklists, made from the standard task list and ticked off
 * as each task is done.
 */
class OnboardingController extends Controller
{
    public function index(): View
    {
        $checklists = OnboardingChecklist::with('user')
            ->withCount(['items', 'items as done_count' => fn ($query) => $query->whereNotNull('done_at')])
            ->orderByDesc('starts_on')->get();

        return view('onboarding.index', [
            'open' => $checklists->filter(fn (OnboardingChecklist $list): bool => $list->done_count < $list->items_count)->values(),
            'finished' => $checklists->filter(fn (OnboardingChecklist $list): bool => $list->done_count >= $list->items_count)->take(20)->values(),
            'tasks' => OnboardingTask::orderBy('position')->orderBy('id')->get(),
            'people' => User::whereNotIn('id', OnboardingChecklist::pluck('user_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * A checklist for a new starter, copied from today's standard task list.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id'), Rule::unique(OnboardingChecklist::class, 'user_id')],
            'starts_on' => ['required', 'date'],
        ], ['user_id.required' => 'Choose the new starter.', 'user_id.unique' => 'They already have a checklist.']);

        $tasks = OnboardingTask::orderBy('position')->orderBy('id')->get();
        if ($tasks->isEmpty()) {
            return back()->withErrors(['user_id' => 'Add some tasks to the standard list first.']);
        }

        $checklist = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $tasks): OnboardingChecklist {
            $checklist = OnboardingChecklist::create($data + ['created_by_id' => CurrentUser::get()->id]);
            foreach ($tasks->values() as $position => $task) {
                $checklist->items()->create(['title' => $task->title, 'position' => $position]);
            }

            return $checklist;
        });

        return redirect()->route('onboarding.show', $checklist)->with('status', "Started a checklist for {$checklist->user->name}.");
    }

    public function show(OnboardingChecklist $checklist): View
    {
        return view('onboarding.show', ['checklist' => $checklist->load(['user', 'createdBy', 'items.doneBy'])]);
    }

    /**
     * Tick a task off, or untick it if it was ticked by mistake.
     */
    public function toggle(OnboardingChecklist $checklist, OnboardingItem $item): RedirectResponse
    {
        abort_unless($item->onboarding_checklist_id === $checklist->id, 404);

        if ($item->done_at === null) {
            $changed = OnboardingItem::whereKey($item->id)->whereNull('done_at')->update(['done_at' => now(), 'done_by_id' => CurrentUser::get()->id, 'updated_at' => now()]);
            $message = $changed ? "Done: {$item->title}." : 'Someone else has just ticked that off.';
        } else {
            OnboardingItem::whereKey($item->id)->update(['done_at' => null, 'done_by_id' => null, 'updated_at' => now()]);
            $message = "Not done yet: {$item->title}.";
        }

        return redirect()->to(route('onboarding.show', $checklist).'#item-'.$item->id)->with('status', $message);
    }

    public function destroy(OnboardingChecklist $checklist): RedirectResponse
    {
        $checklist->delete();

        return redirect()->route('onboarding.index')->with('status', "Removed the checklist for {$checklist->user?->name}.");
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('task', [
            'title' => ['required', 'string', 'max:120', Rule::unique(OnboardingTask::class, 'title')],
        ], ['title.unique' => 'That task is already on the list.']);

        $task = OnboardingTask::create($data + ['position' => (int) OnboardingTask::max('position') + 1]);

        return back()->with('status', "Added “{$task->title}” to the standard list. New checklists will include it.");
    }

    public function destroyTask(OnboardingTask $task): RedirectResponse
    {
        $task->delete();

        return back()->with('status', "Took “{$task->title}” off the standard list. Existing checklists keep it.");
    }
}
