<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\FgasCheck;
use App\Models\FgasUnit;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * F-gas: equipment holding fluorinated refrigerant, how much it holds in
 * tonnes of CO2 equivalent, and the leak checks that follow from it.
 */
class FgasController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $inUse = FgasUnit::with(['building', 'lastCheck'])->inUse()->orderBy('reference')->get();
        $units = ($tab === 'retired' ? FgasUnit::with(['building', 'lastCheck'])->whereNotNull('retired_on')->orderBy('reference')->get() : $inUse)
            ->when($search !== '', fn ($units) => $units->filter(fn (FgasUnit $unit): bool => Str::contains(
                mb_strtolower($unit->reference.' '.$unit->name.' '.$unit->refrigerant.' '.$unit->location), mb_strtolower($search),
            )));

        $order = ['leak' => 0, 'never' => 1, 'overdue' => 2, 'due' => 3, 'ok' => 4, 'exempt' => 5, 'retired' => 6];
        if ($tab === 'attention') {
            $units = $units->filter(fn (FgasUnit $unit): bool => in_array($unit->status(), ['leak', 'never', 'overdue', 'due'], true) || $unit->needsLeakDetection())
                ->sortBy(fn (FgasUnit $unit): string => $order[$unit->status()].($unit->nextDueOn()?->format('Ymd') ?? '0'));
        }

        $added = FgasCheck::whereIn('fgas_unit_id', $inUse->modelKeys())->where('checked_on', '>=', today()->subYear())->whereNotNull('refilled_kg')->get(['fgas_unit_id', 'refilled_kg', 'gwp']);

        return view('fgas.index', [
            'tab' => $tab,
            'search' => $search,
            'units' => $units->values(),
            'counts' => $inUse->countBy(fn (FgasUnit $unit): string => $unit->status()),
            'tonnes' => $inUse->sum(fn (FgasUnit $unit): float => $unit->tonnesCo2e()),
            'addedKg' => $added->sum('refilled_kg'),
            'addedTonnes' => $added->sum(fn (FgasCheck $check): float => $check->refilled_kg * $check->setRelation('unit', $inUse->find($check->fgas_unit_id))->gwpAtTheTime() / 1000),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(FgasUnit $fgasUnit): View
    {
        return view('fgas.show', [
            'unit' => $fgasUnit->load(['building', 'lastCheck', 'checks.user']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = FgasUnit::create($this->validated($request));

        return redirect()->route('fgas.show', $unit)->with('status', "Added {$unit->reference}: ".number_format($unit->tonnesCo2e(), 2).' tonnes CO2e. '
            .($unit->checkEveryMonths() === null ? 'Under 5 tonnes, so it doesn’t need regular leak checks.' : 'Record its last leak check.'));
    }

    public function update(Request $request, FgasUnit $fgasUnit): RedirectResponse
    {
        $fgasUnit->update($this->validated($request, $fgasUnit));

        return redirect()->route('fgas.show', $fgasUnit)->with('status', 'Saved.');
    }

    public function retire(FgasUnit $fgasUnit): RedirectResponse
    {
        $retiring = $fgasUnit->retired_on === null;
        $fgasUnit->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('fgas.show', $fgasUnit)->with('status', $retiring
            ? "{$fgasUnit->reference} retired. Keep its records for 5 years, and have the gas recovered by a certified engineer."
            : "{$fgasUnit->reference} is back in use.");
    }

    /**
     * Records a leak check. A leak needs a note, and is checked again
     * within a month of the repair.
     */
    public function storeCheck(Request $request, FgasUnit $fgasUnit): RedirectResponse
    {
        abort_if($fgasUnit->retired_on !== null, 422, 'That unit has been retired.');
        $data = validator($request->all(), [
            'checked_on' => ['required', 'date', 'before_or_equal:today'],
            'engineer' => ['required', 'string', 'max:120'],
            'result' => ['required', Rule::in(['none', 'leak'])],
            'repaired' => ['nullable', 'boolean'],
            'refilled_kg' => ['nullable', 'numeric', 'min:0.01', 'max:999999'],
            'notes' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('result') === 'leak')],
        ], [
            'checked_on.before_or_equal' => 'The check can’t be in the future.',
            'notes.required' => 'Say where it leaked and what was done.',
        ])->after(function (Validator $validator) use ($request, $fgasUnit): void {
            $refilled = $request->input('refilled_kg');
            if (is_numeric($refilled) && (float) $refilled > $fgasUnit->charge_kg) {
                $validator->errors()->add('refilled_kg', 'That is more than it holds ('.number_format($fgasUnit->charge_kg, 2).' kg).');
            }
            if ($request->boolean('repaired') && $request->input('result') !== 'leak') {
                $validator->errors()->add('repaired', 'Only a leak can be repaired.');
            }
        })->validateWithBag('check');

        $leak = $data['result'] === 'leak';
        $check = $fgasUnit->checks()->create([
            'checked_on' => $data['checked_on'], 'engineer' => trim($data['engineer']), 'leak_found' => $leak, 'repaired' => $leak && (bool) ($data['repaired'] ?? false),
            'refilled_kg' => $data['refilled_kg'] ?? null, 'refrigerant' => $fgasUnit->refrigerant, 'gwp' => $fgasUnit->gwp,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null, 'user_id' => CurrentUser::get()->id,
        ]);
        $fgasUnit->load('lastCheck');
        $later = $fgasUnit->lastCheck->is($check) ? null : $fgasUnit->lastCheck;

        $message = match (true) {
            $later !== null => ($leak ? "Leak recorded on {$fgasUnit->reference}." : 'Check saved.')
                ." The one on {$later->checked_on->format('j M Y')} is later, so it still sets {$fgasUnit->reference}’s status.",
            $leak && ($data['repaired'] ?? false) => "Leak recorded on {$fgasUnit->reference} and repaired. Check it again by {$fgasUnit->nextDueOn()->format('j M Y')} to show the repair worked.",
            $leak => "Leak recorded on {$fgasUnit->reference}. Repair it as soon as possible and check it again by {$fgasUnit->nextDueOn()->format('j M Y')}.",
            $fgasUnit->nextDueOn() === null => 'Check saved. It doesn’t need regular leak checks.',
            default => 'Check saved. Next one due by '.$fgasUnit->nextDueOn()->format('j M Y').'.',
        };
        if (($data['refilled_kg'] ?? null) !== null && $fgasUnit->isTopUpBanned()) {
            $message .= ' Only recycled or reclaimed refrigerant can be used to top it up.';
        }

        return redirect()->route('fgas.show', $fgasUnit)->with('status', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?FgasUnit $unit = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);
        $refrigerant = trim((string) $request->input('refrigerant'));
        $known = collect(FgasUnit::REFRIGERANTS)->keys()->first(fn (string $name): bool => strcasecmp($name, $refrigerant) === 0);
        $request->merge(['refrigerant' => $known ?? Str::upper($refrigerant)]);
        if ($known !== null && blank($request->input('gwp'))) {
            $request->merge(['gwp' => FgasUnit::REFRIGERANTS[$known]]);
        }

        $data = $request->validateWithBag('unit', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 -]+$/', Rule::unique(FgasUnit::class, 'reference')->ignore($unit)],
            'name' => ['required', 'string', 'max:120'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'refrigerant' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'gwp' => ['required', 'integer', 'min:1', 'max:30000'],
            'charge_kg' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'has_leak_detection' => ['nullable', 'boolean'],
        ], [
            'reference.unique' => 'There is already a unit with that reference.',
            'reference.regex' => 'Use letters, numbers, spaces and dashes only.',
            'refrigerant.required' => 'Say which refrigerant it holds; it’s on the unit’s label, e.g. R410A.',
            'refrigerant.regex' => 'Write it as on the label, e.g. R410A.',
            'gwp.required' => 'Give its GWP (global warming potential); it’s on the label or the refrigerant’s data sheet.',
            'charge_kg.required' => 'Give how much it holds in kg; it’s on the unit’s label.',
        ]);

        return [...$data, 'has_leak_detection' => (bool) ($data['has_leak_detection'] ?? false)];
    }
}
