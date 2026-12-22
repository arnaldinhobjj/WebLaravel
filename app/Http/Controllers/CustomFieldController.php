<?php

namespace App\Http\Controllers;

use App\Models\CustomField;
use App\Support\CustomFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings → Custom fields: extra fields admins add to equipment,
 * suppliers, vehicles, buildings and contracts.
 */
class CustomFieldController extends Controller
{
    public function index(): View
    {
        return view('settings.custom-fields', [
            'fieldsByArea' => CustomField::withCount('values')->orderBy('position')->orderBy('id')->get()->groupBy('area'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        if (CustomField::where('area', $data['area'])->count() >= CustomFields::MAX_PER_AREA) {
            throw ValidationException::withMessages(['label' => 'That kind of record already has '.CustomFields::MAX_PER_AREA.' fields.']);
        }

        $field = CustomField::create([...$data, 'position' => (int) CustomField::where('area', $data['area'])->max('position') + 1]);

        return redirect()->route('custom-fields.index')->with('status', "Added “{$field->label}” to ".CustomFields::AREAS[$field->area]['label'].'.');
    }

    public function update(Request $request, CustomField $field): RedirectResponse
    {
        $field->update($this->validated($request, false, $field));

        return redirect()->route('custom-fields.index')->with('status', "Saved “{$field->label}”.");
    }

    /** Swaps a field with the one before or after it. */
    public function move(Request $request, CustomField $field): RedirectResponse
    {
        $siblings = CustomField::where('area', $field->area)->orderBy('position')->orderBy('id')->get()->values();
        $index = $siblings->search(fn (CustomField $sibling): bool => $sibling->is($field));
        $other = $siblings->get($index + ($request->input('direction') === 'up' ? -1 : 1));

        if ($other !== null) {
            $siblings->each(fn (CustomField $sibling, int $position) => $sibling->position = $position);
            [$field->position, $other->position] = [$other->position, $field->position];
            $siblings->each->save();
        }

        return redirect()->route('custom-fields.index');
    }

    public function destroy(CustomField $field): RedirectResponse
    {
        $field->delete();

        return redirect()->route('custom-fields.index')->with('status', "Removed “{$field->label}” and what was filled in for it.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating, ?CustomField $field = null): array
    {
        $data = $request->validate([
            'area' => [Rule::requiredIf($creating), Rule::in(array_keys(CustomFields::AREAS))],
            'label' => ['required', 'string', 'max:80'],
            'type' => [Rule::requiredIf($creating), Rule::in(array_keys(CustomField::TYPES))],
            'options' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn (): bool => ($creating ? $request->input('type') : $field?->type) === 'choice')],
            'is_required' => ['boolean'],
            'show_in_list' => ['boolean'],
        ], ['options.required' => 'List the choices, one per line.']);

        $data['is_required'] = $request->boolean('is_required');
        $data['show_in_list'] = $request->boolean('show_in_list');
        if (! $creating) {
            // The kind of record and the type stay as they were, so stored values still fit.
            unset($data['area'], $data['type']);
        }

        return $data;
    }
}
