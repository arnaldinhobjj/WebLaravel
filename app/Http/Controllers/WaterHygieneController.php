<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\WaterCheck;
use App\Models\WaterOutlet;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The water hygiene log: weekly flushes of little-used outlets and monthly
 * temperature checks, with anything overdue or out of range first.
 */
class WaterHygieneController extends Controller
{
    public function index(): View
    {
        $outlets = WaterOutlet::with(['building', 'lastFlush.user', 'lastTemperature.user'])->orderBy('name')->get()
            ->sortBy(fn (WaterOutlet $outlet): string => ($outlet->needsAttention() ? '0' : '1').$outlet->name)
            ->values();

        return view('water.index', [
            'outlets' => $outlets,
            'attention' => $outlets->filter->needsAttention()->count(),
            'recent' => WaterCheck::with(['outlet', 'user'])->latest('checked_at')->latest('id')->limit(20)->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeOutlet(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique(WaterOutlet::class, 'name')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'supply' => ['required', Rule::in(array_keys(WaterOutlet::SUPPLIES))],
            'little_used' => ['nullable', 'boolean'],
        ], ['name.unique' => 'There is already an outlet with that name.']);

        $outlet = WaterOutlet::create(['little_used' => $request->boolean('little_used')] + $data);

        return redirect()->route('water.index')->with('status', "Added {$outlet->name} to the water log.");
    }

    public function flush(WaterOutlet $outlet): RedirectResponse
    {
        abort_unless($outlet->little_used, 422, 'Only little-used outlets are flushed.');
        WaterCheck::create(['water_outlet_id' => $outlet->id, 'kind' => 'flush', 'checked_at' => now(), 'user_id' => CurrentUser::get()->id]);

        return redirect()->route('water.index')->with('status', "Flushed {$outlet->name}.");
    }

    /**
     * Record a temperature reading. An out-of-range reading is saved all the
     * same, and the person is told what to do about it.
     */
    public function temperature(Request $request, WaterOutlet $outlet): RedirectResponse
    {
        $data = $request->validateWithBag('outlet'.$outlet->id, [
            'temperature' => ['required', 'numeric', 'min:0', 'max:95', 'decimal:0,1'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['temperature.decimal' => 'Give the temperature to one decimal place at most, such as 52.5.']);

        $temperature = (float) $data['temperature'];
        WaterCheck::create(['water_outlet_id' => $outlet->id, 'kind' => 'temperature', 'temperature' => $temperature, 'checked_at' => now(), 'user_id' => CurrentUser::get()->id, 'note' => $data['note'] ?? null]);

        $reading = number_format($temperature, 1).'°C';
        if ($outlet->isOutOfRange($temperature)) {
            return redirect()->route('water.index')->with('warning', "{$outlet->name} read {$reading}; it should be {$outlet->safeRange()}. Run the outlet for two minutes and check again, and report it if it is still out.");
        }

        return redirect()->route('water.index')->with('status', "{$outlet->name} read {$reading}.");
    }

    public function destroyOutlet(WaterOutlet $outlet): RedirectResponse
    {
        $outlet->delete();

        return redirect()->route('water.index')->with('status', "Removed {$outlet->name} and its history.");
    }
}
