<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\FireDoor;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Fire doors: the register and the regular inspections that check each
 * door still holds back fire and smoke.
 */
class FireDoorController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $doors = FireDoor::with(['building', 'lastInspection'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inUse = $tab === 'retired' ? collect() : $doors;
        $order = ['failed' => 0, 'never' => 1, 'overdue' => 2, 'due' => 3, 'ok' => 4, 'retired' => 5];
        if ($tab === 'attention') {
            $doors = $doors->filter(fn (FireDoor $door): bool => $door->status() !== 'ok')
                ->sortBy(fn (FireDoor $door): string => $order[$door->status()].($door->nextDueOn()?->format('Ymd') ?? '0'))->values();
        }

        return view('fire-doors.index', [
            'tab' => $tab,
            'search' => $search,
            'doors' => $doors,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (FireDoor $door): string => $door->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(FireDoor $door): View
    {
        return view('fire-doors.show', [
            'door' => $door->load(['building', 'lastInspection', 'inspections.user']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $door = FireDoor::create($this->validated($request));

        return redirect()->route('fire-doors.show', $door)->with('status', "Added {$door->reference}. Inspect it to start its record.");
    }

    public function update(Request $request, FireDoor $door): RedirectResponse
    {
        $door->update($this->validated($request, $door));

        return redirect()->route('fire-doors.show', $door)->with('status', 'Saved.');
    }

    public function retire(FireDoor $door): RedirectResponse
    {
        $retiring = $door->retired_on === null;
        $door->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('fire-doors.show', $door)->with('status', $retiring ? "{$door->reference} retired." : "{$door->reference} is back in use.");
    }

    /**
     * An inspection: every check that holds is ticked; any left unticked is
     * a fault, and the door fails.
     */
    public function storeInspection(Request $request, FireDoor $door): RedirectResponse
    {
        abort_if($door->retired_on !== null, 422, 'That door has been retired.');
        $data = $request->validateWithBag('inspection', [
            'inspected_on' => ['required', 'date', 'before_or_equal:today'],
            'ok' => ['array'],
            'ok.*' => ['string', Rule::in(array_keys(FireDoor::CHECKS))],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['inspected_on.before_or_equal' => 'The inspection can’t be in the future.']);

        $faults = array_values(array_diff(array_keys(FireDoor::CHECKS), $data['ok'] ?? []));
        if ($faults !== [] && trim((string) ($data['notes'] ?? '')) === '') {
            return back()->withInput()->withErrors(['notes' => 'Say what needs fixing.'], 'inspection');
        }

        $door->inspections()->create([
            'inspected_on' => $data['inspected_on'], 'passed' => $faults === [], 'faults' => $faults ?: null,
            'notes' => $data['notes'] ?? null, 'user_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('fire-doors.show', $door)->with('status', $faults === []
            ? "Inspection recorded. Next due {$door->refresh()->nextDueOn()->format('j M Y')}."
            : "{$door->reference} failed on ".count($faults).' '.str('check')->plural(count($faults)).'. Get it repaired, then inspect it again.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?FireDoor $door = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('door', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(FireDoor::class, 'reference')->ignore($door)],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
            'rating' => ['required', Rule::in(array_keys(FireDoor::RATINGS))],
            'inspect_months' => ['required', 'integer', Rule::in(array_keys(FireDoor::INSPECT_MONTHS))],
        ], [
            'reference.unique' => 'There is already a door with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
            'location.required' => 'Say where the door is.',
        ]);
    }
}
