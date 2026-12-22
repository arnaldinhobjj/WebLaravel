<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Incident;
use App\Models\User;
use App\Services\BuildingSafety;
use App\Support\CurrentUser;
use App\Support\CustomFields;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The buildings and sites: who looks after each one, and what is going on in
 * it (maintenance due, open incidents, work orders).
 */
class BuildingController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim((string) $request->string('q'));

        $buildings = Building::with('contact')
            ->withCount([
                'maintenanceTasks as overdue_count' => fn (Builder $query) => $query->where('next_due_on', '<', today()),
                'maintenanceTasks',
                'workOrders as open_work_orders_count' => fn (Builder $query) => $query->active(),
                'incidents as open_incidents_count' => fn (Builder $query) => $query->where('status', '!=', 'closed'),
            ])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = Like::contains(mb_strtolower($term));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(code) like ? escape \'!\'', [$like])->orWhereRaw('lower(address) like ? escape \'!\'', [$like])
                    ->orWhere(fn (Builder $custom) => CustomFields::orWhereValueLike($custom, 'buildings', $term)));
            })
            ->orderBy('name')
            ->get();

        return view('buildings.index', ['buildings' => $buildings, 'term' => $term, 'customColumns' => CustomFields::listColumns('buildings', $buildings)]);
    }

    public function create(): View
    {
        return view('buildings.form', ['building' => new Building, 'people' => $this->people()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $building = Building::create(Arr::except($request->validate([...$this->rules(), ...CustomFields::rules('buildings')], [], CustomFields::attributes('buildings')), 'custom'));
        CustomFields::save('buildings', $building, $request->input('custom', []));

        return redirect()->route('buildings.show', $building)->with('status', "Added {$building->name}.");
    }

    public function show(Building $building): View
    {
        $me = CurrentUser::get();

        return view('buildings.show', [
            'building' => $building->load('contact'),
            'tasks' => $me->can('maintenance.view') ? $building->maintenanceTasks()->with('assignee')->orderBy('next_due_on')->get() : null,
            'incidents' => $me->can('incidents.view')
                ? Incident::visibleTo($me)->where('building_id', $building->id)->where('status', '!=', 'closed')->orderByDesc('occurred_at')->get()
                : null,
            'workOrders' => $me->can('work_orders.view') ? $building->workOrders()->active()->with('assignee')->orderBy('due_on')->get() : null,
            'safety' => (new BuildingSafety($building, $me))->registers(),
        ]);
    }

    public function edit(Building $building): View
    {
        return view('buildings.form', ['building' => $building, 'people' => $this->people()]);
    }

    public function update(Request $request, Building $building): RedirectResponse
    {
        $building->update(Arr::except($request->validate([...$this->rules($building), ...CustomFields::rules('buildings')], [], CustomFields::attributes('buildings')), 'custom'));
        CustomFields::save('buildings', $building, $request->input('custom', []));

        return redirect()->route('buildings.show', $building)->with('status', 'Saved.');
    }

    /**
     * Removes the building; its tasks and incidents stay, without a building.
     */
    public function destroy(Building $building): RedirectResponse
    {
        $building->delete();

        return redirect()->route('buildings.index')->with('status', "Removed {$building->name}.");
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(?Building $building = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', Rule::unique(Building::class, 'name')->ignore($building)],
            'code' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'floors' => ['nullable', 'integer', 'min:0', 'max:200'],
            'contact_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
