<?php

namespace App\Http\Controllers;

use App\Models\ExitInterview;
use App\Models\LeaverChecklist;
use App\Models\LeaverItem;
use App\Models\LeaverTask;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Leaver checklists, made from the standard task list and ticked off as
 * each task is done, with what the leaver still has to hand back.
 */
class LeaverController extends Controller
{
    public function index(): View
    {
        $checklists = LeaverChecklist::with('user')
            ->withCount(['items', 'items as done_count' => fn ($query) => $query->whereNotNull('done_at')])
            ->orderBy('leaves_on')->get();

        return view('leavers.index', [
            'open' => $checklists->filter(fn (LeaverChecklist $list): bool => $list->done_count < $list->items_count)->values(),
            'finished' => $checklists->filter(fn (LeaverChecklist $list): bool => $list->done_count >= $list->items_count)->sortByDesc('leaves_on')->take(20)->values(),
            'tasks' => LeaverTask::orderBy('position')->orderBy('id')->get(),
            'people' => User::whereNotIn('id', LeaverChecklist::pluck('user_id'))->orderBy('name')->get(['id', 'name']),
            'exitSummary' => CurrentUser::get()->can('onboarding.edit') ? ExitInterview::summary() : null,
        ]);
    }

    /**
     * A checklist for a leaver, copied from today's standard task list.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id'), Rule::unique(LeaverChecklist::class, 'user_id')],
            'leaves_on' => ['required', 'date'],
        ], ['user_id.required' => 'Choose who is leaving.', 'user_id.unique' => 'They already have a checklist.']);

        $tasks = LeaverTask::orderBy('position')->orderBy('id')->get();
        if ($tasks->isEmpty()) {
            return back()->withErrors(['user_id' => 'Add some tasks to the standard list first.']);
        }

        $checklist = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $tasks): LeaverChecklist {
            $checklist = LeaverChecklist::create($data + ['created_by_id' => CurrentUser::get()->id]);
            foreach ($tasks->values() as $position => $task) {
                $checklist->items()->create(['title' => $task->title, 'position' => $position]);
            }

            return $checklist;
        });

        return redirect()->route('leavers.show', $checklist)->with('status', "Started a leaver checklist for {$checklist->user->name}.");
    }

    public function show(LeaverChecklist $checklist): View
    {
        return view('leavers.show', [
            'checklist' => $checklist->load(['user', 'createdBy', 'items.doneBy', 'exitInterview.heldBy']),
            'holdings' => $checklist->holdings(),
        ]);
    }

    /**
     * Tick a task off, or untick it if it was ticked by mistake.
     */
    public function toggle(LeaverChecklist $checklist, LeaverItem $item): RedirectResponse
    {
        abort_unless($item->leaver_checklist_id === $checklist->id, 404);

        if ($item->done_at === null) {
            $changed = LeaverItem::whereKey($item->id)->whereNull('done_at')->update(['done_at' => now(), 'done_by_id' => CurrentUser::get()->id, 'updated_at' => now()]);
            $message = $changed ? "Done: {$item->title}." : 'Someone else has just ticked that off.';
        } else {
            LeaverItem::whereKey($item->id)->update(['done_at' => null, 'done_by_id' => null, 'updated_at' => now()]);
            $message = "Not done yet: {$item->title}.";
        }

        return redirect()->to(route('leavers.show', $checklist).'#item-'.$item->id)->with('status', $message);
    }

    /**
     * Records the exit interview, or corrects it.
     */
    public function saveExitInterview(Request $request, LeaverChecklist $checklist): RedirectResponse
    {
        $data = $request->validateWithBag('exit', [
            'held_on' => ['required', 'date', 'before_or_equal:today'],
            'reasons' => ['required', 'array', 'min:1'],
            'reasons.*' => ['string', 'distinct', Rule::in(array_keys(ExitInterview::REASONS))],
            'would_return' => ['required', Rule::in(array_keys(ExitInterview::WOULD_RETURN))],
            'comments' => ['nullable', 'string', 'max:5000'],
        ], [
            'held_on.before_or_equal' => 'Record the interview once it has happened.',
            'reasons.required' => 'Tick at least one reason they gave for leaving.',
            'would_return.required' => 'Say whether they’d come back.',
        ]);

        $checklist->exitInterview()->updateOrCreate([], [
            'held_on' => $data['held_on'], 'reasons' => array_values($data['reasons']), 'would_return' => $data['would_return'],
            'comments' => $data['comments'] ?? null, 'held_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('leavers.show', $checklist)->with('status', 'Exit interview saved.');
    }

    public function destroy(LeaverChecklist $checklist): RedirectResponse
    {
        $checklist->delete();

        return redirect()->route('leavers.index')->with('status', "Removed the leaver checklist for {$checklist->user?->name}.");
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('task', [
            'title' => ['required', 'string', 'max:120', Rule::unique(LeaverTask::class, 'title')],
        ], ['title.unique' => 'That task is already on the list.']);

        $task = LeaverTask::create($data + ['position' => (int) LeaverTask::max('position') + 1]);

        return back()->with('status', "Added “{$task->title}” to the standard list. New checklists will include it.");
    }

    public function destroyTask(LeaverTask $task): RedirectResponse
    {
        $task->delete();

        return back()->with('status', "Took “{$task->title}” off the standard list. Existing checklists keep it.");
    }
}
