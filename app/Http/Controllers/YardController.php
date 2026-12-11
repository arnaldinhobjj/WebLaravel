<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\LoadingDock;
use App\Models\YardTrailer;
use App\Support\CurrentUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The yard: trailers checked in at the gate, moved onto and off the docks,
 * and checked out again, with how long each has stood.
 */
class YardController extends Controller
{
    public const TABS = ['yard' => 'In the yard', 'history' => 'Left'];

    public function index(Request $request): View
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'yard';
        $building = $request->filled('building') ? Building::find($request->integer('building')) : null;
        $onYard = YardTrailer::with(['building', 'dock'])->onYard()->when($building, fn ($query) => $query->where('building_id', $building->id))->orderBy('arrived_at')->get();

        return view('yard.index', [
            'tab' => $tab,
            'building' => $building,
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'docks' => LoadingDock::where('out_of_use', false)->orderBy('name')->get(['id', 'name', 'building_id']),
            'onYard' => $onYard,
            'left' => $tab === 'history'
                ? YardTrailer::with(['building', 'checkedOutBy'])->whereNotNull('departed_at')->when($building, fn ($query) => $query->where('building_id', $building->id))->orderByDesc('departed_at')->paginate(25)->withQueryString()
                : null,
            'onDocks' => $onYard->whereNotNull('loading_dock_id')->count(),
            'waitingToUnload' => $onYard->where('purpose', 'inbound')->whereNull('loading_dock_id')->where('load', '!=', 'empty')->count(),
            'overstaying' => $onYard->filter->isOverstaying()->count(),
        ]);
    }

    /**
     * Checks a trailer in at the gate.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('checkIn', [
            'trailer_number' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \-]*$/'],
            'haulier' => ['required', 'string', 'max:120'],
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
            'bay' => ['nullable', 'string', 'max:20'],
            'purpose' => ['required', Rule::in(array_keys(YardTrailer::PURPOSES))],
            'load' => ['required', Rule::in(array_keys(YardTrailer::LOADS))],
            'seal_number' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], ['trailer_number.regex' => 'Use the number painted on the trailer: letters, numbers, spaces and dashes.']);

        $number = mb_strtoupper(trim(preg_replace('/\s+/', ' ', $data['trailer_number'])));
        $alreadyHere = fn (): ValidationException => ValidationException::withMessages(['trailer_number' => "{$number} is already in the yard; check it out first."])->errorBag('checkIn');
        if (YardTrailer::where('on_yard_number', YardTrailer::normalise($number))->exists()) {
            throw $alreadyHere();
        }

        try {
            YardTrailer::create([
                ...$data,
                'trailer_number' => $number,
                'haulier' => trim($data['haulier']),
                'bay' => filled($data['bay'] ?? null) ? mb_strtoupper(trim($data['bay'])) : null,
                'seal_number' => filled($data['seal_number'] ?? null) ? trim($data['seal_number']) : null,
                'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                'arrived_at' => now(),
                'checked_in_by_id' => CurrentUser::get()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $alreadyHere();
        }

        return redirect()->route('yard.index')->with('status', "Checked in {$number}.");
    }

    /**
     * Moves a trailer to another bay or dock, or records its load and seal.
     */
    public function update(Request $request, YardTrailer $trailer): RedirectResponse
    {
        abort_unless($trailer->isOnYard(), 409, 'This trailer has left the yard.');
        $bag = 'move'.$trailer->id;
        $data = $request->validateWithBag($bag, [
            'bay' => ['nullable', 'string', 'max:20'],
            'load' => ['required', Rule::in(array_keys(YardTrailer::LOADS))],
            'loading_dock_id' => ['nullable', 'integer', Rule::exists(LoadingDock::class, 'id')->where('building_id', $trailer->building_id)->where('out_of_use', false)],
            'seal_number' => ['nullable', 'string', 'max:30'],
        ], ['loading_dock_id.exists' => 'Pick a dock in use at '.$trailer->building?->name.'.']);

        $dockId = filled($data['loading_dock_id'] ?? null) ? (int) $data['loading_dock_id'] : null;
        $taken = fn (): ValidationException => ValidationException::withMessages(['loading_dock_id' => 'Another trailer is on '.LoadingDock::find($dockId)?->name.'; move it off first.'])->errorBag($bag);
        if ($dockId !== null && YardTrailer::where('loading_dock_id', $dockId)->whereKeyNot($trailer->id)->exists()) {
            throw $taken();
        }

        $changes = [
            'bay' => filled($data['bay'] ?? null) ? mb_strtoupper(trim($data['bay'])) : null,
            'load' => $data['load'],
            'loading_dock_id' => $dockId,
            'seal_number' => filled($data['seal_number'] ?? null) ? trim($data['seal_number']) : null,
        ];
        try {
            $changed = YardTrailer::whereKey($trailer->id)->whereNull('departed_at')->update([...$changes, 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw $taken();
        }
        abort_unless($changed === 1, 409, 'This trailer has left the yard.');

        return redirect()->route('yard.index')->with('status', "Updated {$trailer->trailer_number}.");
    }

    /**
     * Checks a trailer out at the gate.
     */
    public function depart(Request $request, YardTrailer $trailer): RedirectResponse
    {
        $data = $request->validateWithBag('depart'.$trailer->id, ['departure_seal' => ['nullable', 'string', 'max:30']]);

        $changed = YardTrailer::whereKey($trailer->id)->whereNull('departed_at')->update([
            'departed_at' => now(),
            'departure_seal' => filled($data['departure_seal'] ?? null) ? trim($data['departure_seal']) : null,
            'checked_out_by_id' => CurrentUser::get()->id,
            'on_yard_number' => null,
            'loading_dock_id' => null,
            'updated_at' => now(),
        ]);
        abort_unless($changed === 1, 409, 'This trailer has already left the yard.');

        return redirect()->route('yard.index')->with('status', "Checked out {$trailer->trailer_number} after {$trailer->dwell(now())}.");
    }
}
