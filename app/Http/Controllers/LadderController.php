<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Ladder;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ladders: the register and the detailed inspections that keep each one
 * safe to climb.
 */
class LadderController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $ladders = Ladder::with(['building', 'lastInspection'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inUse = $tab === 'retired' ? collect() : $ladders;
        $order = ['failed' => 0, 'never' => 1, 'overdue' => 2, 'due' => 3, 'ok' => 4, 'retired' => 5];
        if ($tab === 'attention') {
            $ladders = $ladders->filter(fn (Ladder $ladder): bool => $ladder->status() !== 'ok')
                ->sortBy(fn (Ladder $ladder): string => $order[$ladder->status()].($ladder->nextDueOn()?->format('Ymd') ?? '0'))->values();
        }

        return view('ladders.index', [
            'tab' => $tab,
            'search' => $search,
            'ladders' => $ladders,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (Ladder $ladder): string => $ladder->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Ladder $ladder): View
    {
        return view('ladders.show', [
            'ladder' => $ladder->load(['building', 'lastInspection', 'inspections.user']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ladder = Ladder::create($this->validated($request));

        return redirect()->route('ladders.show', $ladder)->with('status', "Added {$ladder->reference}. Inspect it before anyone uses it.");
    }

    public function update(Request $request, Ladder $ladder): RedirectResponse
    {
        $ladder->update($this->validated($request, $ladder));

        return redirect()->route('ladders.show', $ladder)->with('status', 'Saved.');
    }

    public function retire(Ladder $ladder): RedirectResponse
    {
        $retiring = $ladder->retired_on === null;
        $ladder->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('ladders.show', $ladder)->with('status', $retiring ? "{$ladder->reference} retired." : "{$ladder->reference} is back in use.");
    }

    /**
     * A detailed inspection: every check that holds is ticked; any left
     * unticked is a defect, and the ladder fails.
     */
    public function storeInspection(Request $request, Ladder $ladder): RedirectResponse
    {
        abort_if($ladder->retired_on !== null, 422, 'That ladder has been retired.');
        $data = $request->validateWithBag('inspection', [
            'inspected_on' => ['required', 'date', 'before_or_equal:today'],
            'ok' => ['array'],
            'ok.*' => ['string', Rule::in(array_keys(Ladder::CHECKS))],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['inspected_on.before_or_equal' => 'The inspection can’t be in the future.']);

        $faults = array_values(array_diff(array_keys(Ladder::CHECKS), $data['ok'] ?? []));
        if ($faults !== [] && trim((string) ($data['notes'] ?? '')) === '') {
            return back()->withInput()->withErrors(['notes' => 'Say what is wrong with it.'], 'inspection');
        }

        $ladder->inspections()->create([
            'inspected_on' => $data['inspected_on'], 'passed' => $faults === [], 'faults' => $faults ?: null,
            'notes' => $data['notes'] ?? null, 'user_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('ladders.show', $ladder)->with('status', $faults === []
            ? "Inspection recorded. Next due {$ladder->refresh()->nextDueOn()->format('j M Y')}."
            : "{$ladder->reference} failed. Label it “Do not use” and take it out of use until it is repaired or replaced.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Ladder $ladder = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('ladder', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(Ladder::class, 'reference')->ignore($ladder)],
            'kind' => ['required', Rule::in(array_keys(Ladder::KINDS))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'inspect_months' => ['required', 'integer', Rule::in(array_keys(Ladder::INSPECT_MONTHS))],
        ], [
            'reference.unique' => 'There is already a ladder with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
        ]);
    }
}
