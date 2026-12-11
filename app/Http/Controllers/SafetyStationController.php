<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\SafetyStation;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Eyewash stations, drench showers and spill kits: where they are, their
 * weekly flushes or monthly checks, and when their contents expire.
 */
class SafetyStationController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    /**
     * Those who check the stations start on what needs attention; everyone
     * else starts on the full list, to find the nearest one.
     */
    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : ($request->user()->can('safety_stations.check') ? 'attention' : 'all');
        $search = trim((string) $request->query('q', ''));
        $kind = $request->query('kind');
        $kind = in_array($kind, ['eyewash', 'spill'], true) ? $kind : null;

        $stations = SafetyStation::with(['building', 'lastCheck'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($kind === 'spill', fn ($query) => $query->where('kind', 'like', 'spill%'))
            ->when($kind === 'eyewash', fn ($query) => $query->where('kind', 'not like', 'spill%'))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inUse = $tab === 'retired' ? collect() : $stations;
        $order = ['failed' => 0, 'expired' => 1, 'never' => 2, 'overdue' => 3, 'due' => 4, 'expiring' => 5, 'ok' => 6, 'retired' => 7];
        if ($tab === 'attention') {
            $stations = $stations->filter(fn (SafetyStation $station): bool => $station->status() !== 'ok')
                ->sortBy(fn (SafetyStation $station): string => $order[$station->status()].$station->reference)->values();
        }

        return view('safety-stations.index', [
            'tab' => $tab,
            'kind' => $kind,
            'search' => $search,
            'stations' => $stations,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (SafetyStation $station): string => $station->status()),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(SafetyStation $station): View
    {
        return view('safety-stations.show', [
            'station' => $station->load(['building', 'lastCheck', 'checks.user']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $station = SafetyStation::create($this->validated($request));

        return redirect()->route('safety-stations.show', $station)->with('status', "Added {$station->reference}. Check it to start its record.");
    }

    public function update(Request $request, SafetyStation $station): RedirectResponse
    {
        $station->update($this->validated($request, $station));

        return redirect()->route('safety-stations.show', $station)->with('status', 'Saved.');
    }

    public function retire(SafetyStation $station): RedirectResponse
    {
        $retiring = $station->retired_on === null;
        $station->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('safety-stations.show', $station)->with('status', $retiring ? "{$station->reference} retired." : "{$station->reference} is back in use.");
    }

    /**
     * A check: every point that holds is ticked; any left unticked fails
     * it. Restocking or new bottles at the check update the expiry date.
     */
    public function storeCheck(Request $request, SafetyStation $station): RedirectResponse
    {
        abort_if($station->retired_on !== null, 422, 'That station has been retired.');
        $points = array_keys($station->checkList());
        $data = $request->validateWithBag('check', [
            'checked_on' => ['required', 'date', 'before_or_equal:today'],
            'ok' => ['array'],
            'ok.*' => ['string', Rule::in($points)],
            'notes' => ['nullable', 'string', 'max:300'],
            'expires_on' => ['nullable', 'date', 'after:today'],
        ], [
            'checked_on.before_or_equal' => 'The check can’t be in the future.',
            'expires_on.after' => 'New stock should expire in the future.',
        ]);

        $faults = array_values(array_diff($points, $data['ok'] ?? []));
        if ($faults !== [] && trim((string) ($data['notes'] ?? '')) === '') {
            return back()->withInput()->withErrors(['notes' => 'Say what is wrong with it.'], 'check');
        }

        DB::connection($station->getConnectionName())->transaction(function () use ($station, $data, $faults): void {
            $station->checks()->create([
                'checked_on' => $data['checked_on'], 'passed' => $faults === [], 'faults' => $faults ?: null,
                'notes' => $data['notes'] ?? null, 'user_id' => CurrentUser::get()->id,
            ]);
            if (! empty($data['expires_on'])) {
                $station->update(['expires_on' => $data['expires_on']]);
            }
        });

        $station->refresh();

        return redirect()->route('safety-stations.show', $station)->with('status', match ($station->status()) {
            'failed' => "{$station->reference} failed its check. Put it right today, or point people to the nearest other one until it is.",
            'expired' => 'Check recorded, but what’s in it has expired. Replace it and record the new expiry date.',
            'overdue' => 'Check recorded. The next one is already overdue, so check it again now.',
            default => "Check recorded. Next by {$station->nextCheckOn()->format('j M Y')}.",
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SafetyStation $station = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('station', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(SafetyStation::class, 'reference')->ignore($station)],
            'kind' => ['required', Rule::in(array_keys(SafetyStation::KINDS))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
            'expires_on' => ['nullable', 'date'],
        ], [
            'reference.unique' => 'There is already a station with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
            'location.required' => 'Say where it is, so people can find it in a hurry.',
        ]);
    }
}
