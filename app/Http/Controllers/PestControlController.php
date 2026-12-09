<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\PestSighting;
use App\Models\PestVisit;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pest control: sightings anyone can report, and contractor visits that can
 * close the sightings they dealt with.
 */
class PestControlController extends Controller
{
    public function index(): View
    {
        return view('pests.index', [
            'open' => PestSighting::open()->with(['building', 'reportedBy'])->oldest()->get(),
            'resolved' => PestSighting::whereNotNull('resolved_at')->with(['building', 'resolvedBy'])->latest('resolved_at')->limit(10)->get(),
            'visits' => PestVisit::with(['user', 'sightings'])->orderByDesc('visited_on')->orderByDesc('id')->limit(10)->get(),
            'nextVisitOn' => PestVisit::nextDueOn(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeSighting(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('sighting', [
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
            'pest' => ['required', Rule::in(array_keys(PestSighting::PESTS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        PestSighting::create($data + ['reported_by_id' => CurrentUser::get()->id]);

        return redirect()->route('pests.index')->with('status', 'Sighting reported. Thanks — facilities will deal with it.');
    }

    /**
     * Close a sighting with what was done. Only an open sighting changes.
     */
    public function resolve(Request $request, PestSighting $sighting): RedirectResponse
    {
        $data = $request->validate(['resolution' => ['required', 'string', 'max:300']], ['resolution.required' => 'Say what was done.']);

        $changed = PestSighting::whereKey($sighting->id)->open()->update([
            'resolved_at' => now(), 'resolved_by_id' => CurrentUser::get()->id, 'resolution' => $data['resolution'],
        ]);

        return redirect()->route('pests.index')->with('status', $changed ? 'Sighting closed.' : 'That sighting was already closed.');
    }

    /**
     * Log a contractor visit, closing any open sightings it dealt with.
     */
    public function storeVisit(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('visit', [
            'visited_on' => ['required', 'date', 'before_or_equal:today'],
            'contractor' => ['required', 'string', 'max:120'],
            'findings' => ['nullable', 'string', 'max:2000'],
            'next_visit_on' => ['nullable', 'date', 'after:visited_on'],
            'sightings' => ['array'],
            'sightings.*' => ['integer'],
        ], [
            'visited_on.before_or_equal' => 'The visit can’t be in the future.',
            'next_visit_on.after' => 'The next visit has to be after this one.',
        ]);
        $me = CurrentUser::get();

        $closed = DB::connection((new PestVisit)->getConnectionName())->transaction(function () use ($data, $me): int {
            $visit = PestVisit::create([
                'visited_on' => $data['visited_on'], 'contractor' => $data['contractor'], 'findings' => $data['findings'] ?? null,
                'next_visit_on' => $data['next_visit_on'] ?? null, 'user_id' => $me->id,
            ]);

            return PestSighting::open()->whereKey($data['sightings'] ?? [])->update([
                'resolved_at' => now(), 'resolved_by_id' => $me->id, 'resolution' => "Dealt with on the {$visit->visited_on->format('j M')} visit", 'pest_visit_id' => $visit->id,
            ]);
        });

        return redirect()->route('pests.index')->with('status', 'Visit logged.'.($closed ? ' Closed '.$closed.' '.str('sighting')->plural($closed).'.' : ''));
    }
}
