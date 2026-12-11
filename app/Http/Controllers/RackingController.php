<?php

namespace App\Http\Controllers;

use App\Models\RackingDamage;
use App\Models\RackingRun;
use App\Models\Warehouse;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Racking: the runs, their inspections, and damage reported by anyone and
 * signed off as repaired by those who look after the warehouses.
 */
class RackingController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $runs = RackingRun::with(['warehouse', 'lastInspection', 'lastExpertInspection', 'openDamages'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(description) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $order = ['red' => 0, 'amber' => 1, 'never' => 2, 'overdue' => 3, 'ok' => 4, 'retired' => 5];
        $counts = $tab === 'retired' ? null : $runs->countBy(fn (RackingRun $run): string => $run->status());
        if ($tab === 'attention') {
            $runs = $runs->filter(fn (RackingRun $run): bool => $run->status() !== 'ok')
                ->sortBy(fn (RackingRun $run): string => $order[$run->status()].$run->reference)->values();
        }

        return view('racking.index', [
            'tab' => $tab,
            'search' => $search,
            'runs' => $runs,
            'counts' => $counts,
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(RackingRun $run): View
    {
        return view('racking.show', [
            'run' => $run->load(['warehouse', 'lastInspection', 'lastExpertInspection', 'openDamages', 'damages.reportedBy', 'damages.repairedBy', 'inspections.user']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $run = RackingRun::create($this->validated($request));

        return redirect()->route('racking.show', $run)->with('status', "Added run {$run->reference}. Record its last expert inspection.");
    }

    public function update(Request $request, RackingRun $run): RedirectResponse
    {
        $run->update($this->validated($request, $run));

        return redirect()->route('racking.show', $run)->with('status', 'Saved.');
    }

    public function retire(RackingRun $run): RedirectResponse
    {
        $retiring = $run->retired_on === null;
        $run->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('racking.show', $run)->with('status', $retiring ? "Run {$run->reference} retired." : "Run {$run->reference} is back in use.");
    }

    public function storeInspection(Request $request, RackingRun $run): RedirectResponse
    {
        abort_if($run->retired_on !== null, 422, 'That run has been retired.');
        $data = $request->validateWithBag('inspection', [
            'inspected_on' => ['required', 'date', 'before_or_equal:today'],
            'kind' => ['required', Rule::in(array_keys(RackingRun::INSPECTION_KINDS))],
            'inspector' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['inspected_on.before_or_equal' => 'The inspection can’t be in the future.']);

        $run->inspections()->create([...$data, 'user_id' => CurrentUser::get()->id]);

        return redirect()->route('racking.show', $run)->with('status', 'Inspection recorded. Report any damage it found below.');
    }

    /**
     * Anyone may report damage they see.
     */
    public function storeDamage(Request $request, RackingRun $run): RedirectResponse
    {
        abort_if($run->retired_on !== null, 422, 'That run has been retired.');
        $data = $request->validateWithBag('damage', [
            'position' => ['required', 'string', 'max:60'],
            'severity' => ['required', Rule::in(array_keys(RackingDamage::SEVERITIES))],
            'description' => ['required', 'string', 'max:300'],
            'found_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'position.required' => 'Say where: bay, beam or upright and level.',
            'found_on.before_or_equal' => 'It can’t be found in the future.',
        ]);

        $damage = $run->damages()->create([
            'position' => $data['position'], 'severity' => $data['severity'], 'description' => $data['description'],
            'found_on' => $data['found_on'] ?? today()->toDateString(), 'reported_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('racking.show', $run)->with('status', match ($damage->severity) {
            'red' => "Red damage reported on run {$run->reference}. Offload it now and keep it out of use until it is repaired.",
            'amber' => "Amber damage reported. Don’t reload it once emptied, and get it repaired by {$damage->repairBy()->format('j M Y')}.",
            default => 'Green damage noted. It will be checked at the next inspection.',
        });
    }

    public function repairDamage(Request $request, RackingRun $run, RackingDamage $damage): RedirectResponse
    {
        abort_unless($damage->racking_run_id === $run->id, 404);
        $data = $request->validateWithBag('repair', ['repair_note' => ['nullable', 'string', 'max:300']]);

        $marked = RackingDamage::whereKey($damage->id)->whereNull('repaired_on')->update([
            'repaired_on' => today(), 'repair_note' => $data['repair_note'] ?? null, 'repaired_by_id' => CurrentUser::get()->id, 'updated_at' => now(),
        ]);

        return redirect()->route('racking.show', $run)->with('status', $marked > 0 ? 'Marked as repaired.' : 'That was already marked as repaired.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?RackingRun $run = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('run', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9 -]+$/', Rule::unique(RackingRun::class, 'reference')->ignore($run)],
            'warehouse_id' => ['nullable', 'integer', Rule::exists(Warehouse::class, 'id')],
            'description' => ['nullable', 'string', 'max:120'],
        ], [
            'reference.unique' => 'There is already a run with that reference.',
            'reference.regex' => 'Use letters, numbers, spaces and dashes only.',
        ]);
    }
}
