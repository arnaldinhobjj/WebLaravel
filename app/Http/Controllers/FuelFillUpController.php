<?php

namespace App\Http\Controllers;

use App\Models\FuelFillUp;
use App\Models\PurchaseOrder;
use App\Models\Vehicle;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Fuel put in fleet vehicles: logged by drivers, shown on the vehicle page.
 */
class FuelFillUpController extends Controller
{
    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validateWithBag('fuel', [
            'filled_on' => ['required', 'date', 'before_or_equal:today'],
            'litres' => ['required', 'decimal:0,2', 'min:0.5', 'max:2000'],
            'cost' => ['required', 'decimal:0,2', 'min:0.01', 'max:20000'],
            'odometer' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'full_tank' => ['boolean'],
        ], [
            'filled_on.before_or_equal' => 'The fill-up can’t be in the future.',
            'cost.decimal' => 'Enter the cost in pounds and pence, such as 72.40.',
        ]);

        if (($data['odometer'] ?? null) !== null) {
            $before = $vehicle->fillUps()->whereNotNull('odometer')->whereDate('filled_on', '<=', $data['filled_on'])->first();
            if ($before !== null && $data['odometer'] < $before->odometer) {
                throw ValidationException::withMessages(['odometer' => "It read {$before->odometer} at the fill-up on {$before->filled_on->format('j M Y')}, so it can’t be lower."])->errorBag('fuel');
            }
            $after = $vehicle->fillUps()->reorder()->whereNotNull('odometer')->whereDate('filled_on', '>', $data['filled_on'])->orderBy('filled_on')->orderBy('id')->first();
            if ($after !== null && $data['odometer'] > $after->odometer) {
                throw ValidationException::withMessages(['odometer' => "It read {$after->odometer} at the later fill-up on {$after->filled_on->format('j M Y')}, so it can’t be higher."])->errorBag('fuel');
            }
        }

        $vehicle->fillUps()->create([
            'filled_on' => $data['filled_on'],
            'litres' => $data['litres'],
            'cost_cents' => PurchaseOrder::parseCents($data['cost']),
            'odometer' => $data['odometer'] ?? null,
            'full_tank' => $request->boolean('full_tank'),
            'user_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('fleet.show', $vehicle)->with('status', 'Fill-up saved: '.rtrim(rtrim(number_format((float) $data['litres'], 2), '0'), '.').' litres for '.PurchaseOrder::money(PurchaseOrder::parseCents($data['cost'])).'.');
    }

    /**
     * Whoever logged a fill-up, or someone who edits the fleet, can take it off.
     */
    public function destroy(Vehicle $vehicle, FuelFillUp $fillUp): RedirectResponse
    {
        abort_unless($fillUp->vehicle_id === $vehicle->id, 404);
        $me = CurrentUser::get();
        abort_unless($fillUp->user_id === $me->id || $me->can('fleet.edit'), 403);

        $fillUp->delete();

        return redirect()->route('fleet.show', $vehicle)->with('status', 'Fill-up removed.');
    }
}
