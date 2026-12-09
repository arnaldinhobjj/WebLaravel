<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\CleaningArea;
use App\Models\CleaningLog;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The cleaning schedule: areas cleaned daily, weekly or monthly, signed off
 * by whoever cleaned them, with overdue areas first.
 */
class CleaningController extends Controller
{
    public function index(): View
    {
        $areas = CleaningArea::with(['building', 'lastClean.user'])->orderBy('name')->get()
            ->sortBy(fn (CleaningArea $area): string => ($area->isOverdue() ? '0' : '1').($area->dueOn()?->toDateString() ?? '0000'))
            ->values();

        return view('cleaning.index', [
            'areas' => $areas,
            'overdue' => $areas->filter->isOverdue()->count(),
            'recent' => CleaningLog::with(['area', 'user'])->latest('cleaned_at')->limit(20)->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeArea(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique(CleaningArea::class, 'name')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'frequency' => ['required', Rule::in(array_keys(CleaningArea::FREQUENCIES))],
            'instructions' => ['nullable', 'string', 'max:500'],
        ], ['name.unique' => 'There is already an area with that name.']);

        $area = CleaningArea::create($data);

        return redirect()->route('cleaning.index')->with('status', "Added {$area->name} to the schedule.");
    }

    /**
     * Sign an area off as cleaned now.
     */
    public function log(Request $request, CleaningArea $area): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        CleaningLog::create(['cleaning_area_id' => $area->id, 'cleaned_at' => now(), 'user_id' => CurrentUser::get()->id, 'note' => $data['note'] ?? null]);

        return redirect()->route('cleaning.index')->with('status', "Signed off {$area->name}.");
    }

    public function destroyArea(CleaningArea $area): RedirectResponse
    {
        $area->delete();

        return redirect()->route('cleaning.index')->with('status', "Removed {$area->name} and its history.");
    }
}
