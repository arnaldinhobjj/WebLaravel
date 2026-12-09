<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Fridge;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Daily fridge and freezer temperatures: anyone logs a reading, and one out
 * of range needs to say what was done about it.
 */
class FridgeController extends Controller
{
    /** Days of readings shown on a fridge's page. */
    public const HISTORY_DAYS = 30;

    public function index(): View
    {
        $fridges = Fridge::inUse()->with(['building', 'lastReading.user'])->orderBy('name')->get();

        return view('fridges.index', [
            'fridges' => $fridges,
            'counts' => $fridges->countBy(fn (Fridge $fridge): string => $fridge->status()),
            'retired' => Fridge::whereNotNull('retired_at')->orderBy('name')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Fridge $fridge): View
    {
        return view('fridges.show', [
            'fridge' => $fridge->load('building'),
            'readings' => $fridge->readings()->with('user')->where('taken_at', '>=', today()->subDays(self::HISTORY_DAYS))->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fridge = Fridge::create($this->validated($request));

        return redirect()->route('fridges.index')->with('status', "Added {$fridge->name}. Log its first reading below.");
    }

    public function update(Request $request, Fridge $fridge): RedirectResponse
    {
        $fridge->update($this->validated($request));

        return redirect()->route('fridges.show', $fridge)->with('status', 'Saved.');
    }

    public function retire(Fridge $fridge): RedirectResponse
    {
        $fridge->update(['retired_at' => $fridge->retired_at ? null : now()]);

        return redirect()->route('fridges.show', $fridge)->with('status', $fridge->retired_at ? "{$fridge->name} is no longer checked." : "{$fridge->name} is back on the list.");
    }

    public function storeReading(Request $request, Fridge $fridge): RedirectResponse
    {
        abort_if($fridge->retired_at !== null, 422, 'That fridge is no longer in use.');
        $bag = "reading{$fridge->id}";
        $data = $request->validateWithBag($bag, [
            'temperature_c' => ['required', 'numeric', 'between:-40,40'],
            'action' => ['nullable', 'string', 'max:300'],
        ], ['temperature_c.between' => 'Enter a temperature between -40 and 40 °C.']);

        $temperature = round((float) $data['temperature_c'], 1);
        $inRange = $fridge->isInRange($temperature);
        if (! $inRange && blank($data['action'] ?? null)) {
            throw ValidationException::withMessages(['action' => Fridge::celsius($temperature).' is outside '.$fridge->range().'. Say what you did, such as moving food or calling maintenance.'])->errorBag($bag);
        }

        $fridge->readings()->create([
            'taken_at' => now(), 'temperature_c' => $temperature, 'in_range' => $inRange,
            'action' => $data['action'] ?? null, 'user_id' => CurrentUser::get()->id,
        ]);

        return back()->with('status', "{$fridge->name}: ".Fridge::celsius($temperature).($inRange ? ' logged.' : ' logged as out of range.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validateWithBag('fridge', [
            'name' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(array_keys(Fridge::KINDS))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'min_c' => ['nullable', 'numeric', 'between:-40,40'],
            'max_c' => ['nullable', 'numeric', 'between:-40,40'],
        ]);

        // Ranges left blank take the kind's usual one.
        $data['min_c'] ??= Fridge::KINDS[$data['kind']]['min'];
        $data['max_c'] ??= Fridge::KINDS[$data['kind']]['max'];
        if ((float) $data['min_c'] >= (float) $data['max_c']) {
            throw ValidationException::withMessages(['max_c' => 'The highest safe temperature must be above the lowest.'])->errorBag('fridge');
        }

        return $data;
    }
}
