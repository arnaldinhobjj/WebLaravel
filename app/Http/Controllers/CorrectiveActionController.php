<?php

namespace App\Http\Controllers;

use App\Models\CorrectiveAction;
use App\Models\Incident;
use App\Models\Risk;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Corrective actions: follow-up work from incidents and risks, each with an
 * owner and a due date, ticked off with a note on what was done.
 */
class CorrectiveActionController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($request->query('tab'), CorrectiveAction::TABS) ? $request->query('tab') : 'mine';
        $visible = fn () => CorrectiveAction::visibleTo($me);

        return view('corrective-actions.index', [
            'me' => $me,
            'tab' => $tab,
            'counts' => collect(CorrectiveAction::TABS)->map(fn (string $label, string $key): int => $visible()->inTab($key, $me)->count())->all(),
            'actions' => $visible()->inTab($tab, $me)->with(['owner', 'incident', 'risk', 'inspectionItem.inspection', 'doneBy'])
                ->when($tab === 'done', fn ($query) => $query->latest('done_at'), fn ($query) => $query->orderBy('due_on'))
                ->paginate(30)->withQueryString(),
        ]);
    }

    public function storeForIncident(Request $request, Incident $incident): RedirectResponse
    {
        abort_unless($incident->isVisibleTo(CurrentUser::get()), 404);
        $incident->correctiveActions()->create($this->validated($request) + ['created_by_id' => CurrentUser::get()->id]);

        return redirect()->to(route('incidents.show', $incident).'#actions')->with('status', 'Action added.');
    }

    public function storeForRisk(Request $request, Risk $risk): RedirectResponse
    {
        $risk->correctiveActions()->create($this->validated($request) + ['created_by_id' => CurrentUser::get()->id]);

        return redirect()->to(route('risks.show', $risk).'#actions')->with('status', 'Action added.');
    }

    /**
     * The owner, or whoever runs the incident or risk, says it's done and how.
     */
    public function complete(Request $request, CorrectiveAction $action): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($action->canBeCompletedBy($me), 403);
        $data = $request->validate(['done_note' => ['required', 'string', 'max:300']], ['done_note.required' => 'Say what was done.']);

        $action->update(['done_note' => $data['done_note'], 'done_at' => now(), 'done_by_id' => $me->id]);

        return back()->with('status', "Done: {$action->title}");
    }

    public function destroy(CorrectiveAction $action): RedirectResponse
    {
        abort_unless($action->isManagedBy(CurrentUser::get()), 403);
        $action->delete();

        return back()->with('status', 'Action removed.');
    }

    /**
     * @return array{title: string, owner_id: int, due_on: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'owner_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
        ], ['due_on.after_or_equal' => 'The due date can’t be in the past.']);
    }
}
