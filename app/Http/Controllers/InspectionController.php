<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\CorrectiveAction;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\InspectionTemplate;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Inspections against checklists: start one, answer it item by item, finish
 * it, and raise corrective actions for the items that failed.
 */
class InspectionController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($request->query('tab'), Inspection::TABS) ? $request->query('tab') : 'open';

        return view('inspections.index', [
            'tab' => $tab,
            'counts' => collect(Inspection::TABS)->map(fn (string $label, string $key): int => Inspection::inTab($key)->count())->all(),
            'inspections' => Inspection::inTab($tab)->with(['building', 'inspector'])
                ->withCount(['items', 'items as answered_count' => fn ($items) => $items->whereNotNull('result'), 'items as failed_count' => fn ($items) => $items->where('result', InspectionItem::FAIL)])
                ->latest($tab === 'open' ? 'created_at' : 'completed_at')->paginate(30)->withQueryString(),
            'templates' => InspectionTemplate::orderBy('name')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'inspection_template_id' => ['required', 'integer', Rule::exists(InspectionTemplate::class, 'id')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:160'],
        ]);
        $template = InspectionTemplate::findOrFail($data['inspection_template_id']);
        $inspection = DB::connection((new Inspection)->getConnectionName())
            ->transaction(fn (): Inspection => Inspection::start($template, CurrentUser::get(), $data));

        return redirect()->route('inspections.show', $inspection)->with('status', "Started: {$template->name}.");
    }

    public function show(Inspection $inspection): View
    {
        $me = CurrentUser::get();
        $inspection->load(['building', 'inspector', 'items.correctiveActions.owner', 'items.correctiveActions.doneBy']);

        return view('inspections.show', [
            'inspection' => $inspection,
            'me' => $me,
            'canAnswer' => $inspection->canBeAnsweredBy($me),
            'canRaise' => $me->hasPermission('inspections.edit'),
            'people' => $me->hasPermission('inspections.edit') ? User::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /**
     * Save the answers so far, or save and finish.
     */
    public function update(Request $request, Inspection $inspection): RedirectResponse
    {
        abort_unless($inspection->canBeAnsweredBy(CurrentUser::get()), 403);
        $data = $request->validate([
            'items' => ['array'],
            'items.*.result' => ['nullable', Rule::in(array_keys(InspectionItem::RESULTS))],
            'items.*.note' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $items = $inspection->items()->get()->keyBy('id');
        foreach ($data['items'] ?? [] as $id => $answer) {
            $items->get($id)?->fill(['result' => $answer['result'] ?? null, 'note' => ($answer['note'] ?? null) ?: null]);
        }
        // Follow-ups whose item didn't get the answer that asks them are cleared.
        foreach ($items as $item) {
            if (! $item->isAsked($items)) {
                $item->fill(['result' => null, 'note' => null]);
            }
            $item->save();
        }
        $items = $items->filter(fn (InspectionItem $item): bool => $item->isAsked($items));
        $inspection->update(['notes' => $data['notes'] ?? null]);

        if (! $request->boolean('finish')) {
            return redirect()->route('inspections.show', $inspection)->with('status', 'Saved. Finish it once every item has an answer.');
        }

        $errors = [];
        foreach ($items as $item) {
            if ($item->result === null) {
                $errors["items.{$item->id}.result"] = 'Answer this one.';
            } elseif ($item->failed() && $item->note === null) {
                $errors["items.{$item->id}.note"] = 'Say what was wrong.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $inspection->update(['completed_at' => now()]);
        if ($inspection->schedule !== null && $inspection->due_on !== null) {
            $inspection->schedule->moveOnFrom($inspection->due_on);
        }
        $failed = $items->filter->failed()->count();

        return redirect()->route('inspections.show', $inspection)->with('status', $failed === 0
            ? 'Finished: everything passed.'
            : "Finished with {$failed} ".str('item')->plural($failed).' failed. Raise an action for each so it gets fixed.');
    }

    public function destroy(Inspection $inspection): RedirectResponse
    {
        $inspection->delete();

        return redirect()->route('inspections.index')->with('status', "Deleted inspection #{$inspection->id}.");
    }

    /**
     * Raise a corrective action from a failed item.
     */
    public function storeAction(Request $request, InspectionItem $item): RedirectResponse
    {
        abort_unless($item->failed(), 422, 'Only a failed item needs an action.');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'owner_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
        ], ['due_on.after_or_equal' => 'The due date can’t be in the past.']);

        CorrectiveAction::create($data + ['inspection_item_id' => $item->id, 'created_by_id' => CurrentUser::get()->id]);

        return redirect()->to(route('inspections.show', $item->inspection_id)."#item-{$item->id}")->with('status', 'Action added.');
    }

    public function templates(): View
    {
        return view('inspections.templates', [
            'templates' => InspectionTemplate::withCount('inspections')->orderBy('name')->get(),
            'template' => new InspectionTemplate,
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        $template = InspectionTemplate::create($this->validatedTemplate($request));

        return redirect()->route('inspections.templates')->with('status', "Added the checklist “{$template->name}” with ".count($template->items).' items.');
    }

    public function editTemplate(InspectionTemplate $template): View
    {
        return view('inspections.template-form', ['template' => $template]);
    }

    public function updateTemplate(Request $request, InspectionTemplate $template): RedirectResponse
    {
        $template->update($this->validatedTemplate($request, $template));

        return redirect()->route('inspections.templates')->with('status', "Saved “{$template->name}”. Inspections already started keep their old items.");
    }

    public function destroyTemplate(InspectionTemplate $template): RedirectResponse
    {
        $template->delete();

        return redirect()->route('inspections.templates')->with('status', "Removed “{$template->name}”. Its past inspections are kept.");
    }

    /**
     * @return array{name: string, description: string|null, items: list<string>}
     */
    private function validatedTemplate(Request $request, ?InspectionTemplate $template = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique(InspectionTemplate::class)->ignore($template)],
            'description' => ['nullable', 'string', 'max:300'],
            'items_text' => ['required', 'string', 'max:20000'],
        ], ['name.unique' => 'There is already a checklist with that name.']);

        $items = InspectionTemplate::itemsFromText($data['items_text']);
        if ($items === []) {
            throw ValidationException::withMessages(['items_text' => 'Add at least one item.']);
        }
        if (str_starts_with($items[0], '> ')) {
            throw ValidationException::withMessages(['items_text' => 'A follow-up (a line starting with >) needs an item above it.']);
        }
        if (count($items) > InspectionTemplate::MAX_ITEMS) {
            throw ValidationException::withMessages(['items_text' => 'A checklist can have at most '.InspectionTemplate::MAX_ITEMS.' items.']);
        }
        if (collect($items)->contains(fn (string $item): bool => mb_strlen($item) > 200)) {
            throw ValidationException::withMessages(['items_text' => 'Keep each item under 200 characters.']);
        }

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'items' => $items];
    }
}
