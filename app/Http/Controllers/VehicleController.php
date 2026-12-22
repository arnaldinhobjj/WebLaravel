<?php

namespace App\Http\Controllers;

use App\Models\FuelFillUp;
use App\Models\ParkingPermit;
use App\Models\PenaltyCharge;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleReading;
use App\Support\CurrentUser;
use App\Support\CustomFields;
use App\Support\Like;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The fleet: company vehicles, their MOT and service dates, and mileage.
 */
class VehicleController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Vehicle::TABS) ? $chosen : 'all';
        $term = trim((string) $request->string('q'));
        $registration = ParkingPermit::normaliseRegistration($term);

        $filtered = fn (): Builder => Vehicle::query()->when($term !== '', function (Builder $query) use ($term, $registration): void {
            $like = Like::contains(mb_strtolower($term));
            $query->where(fn (Builder $match) => $match->whereRaw('lower(make_model) like ? escape \'!\'', [$like])
                ->when($registration !== '', fn (Builder $byRegistration) => $byRegistration->orWhereRaw('registration like ? escape \'!\'', [Like::contains($registration)]))
                ->orWhereHas('driver', fn (Builder $driver) => $driver->whereRaw('lower(name) like ? escape \'!\'', [$like]))
                ->orWhere(fn (Builder $custom) => CustomFields::orWhereValueLike($custom, 'vehicles', $term)));
        });

        $vehicles = $filtered()->inTab($tab)->with(['driver', 'latestReading'])->orderBy('registration')->get();

        return view('fleet.index', [
            'vehicles' => $vehicles,
            'customColumns' => CustomFields::listColumns('vehicles', $vehicles),
            'counts' => collect(Vehicle::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'term' => $term,
        ]);
    }

    public function create(): View
    {
        return view('fleet.form', ['vehicle' => new Vehicle(['kind' => 'van', 'status' => 'active']), 'people' => $this->people()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $vehicle = Vehicle::create($this->validated($request, null));
        CustomFields::save('vehicles', $vehicle, $request->input('custom', []));

        return redirect()->route('fleet.show', $vehicle)->with('status', "Added {$vehicle->registration}.");
    }

    public function show(Vehicle $vehicle): View
    {
        $vehicle->load(['driver', 'readings.user']);
        $readings = $vehicle->readings;
        $me = CurrentUser::get();

        return view('fleet.show', [
            'vehicle' => $vehicle,
            'readings' => $readings->take(20),
            'milesThisYear' => $this->distanceSince($readings, today()->startOfYear()),
            'checks' => $vehicle->checks()->with('user')->limit(10)->get(),
            'charges' => $me->can('penalty_charges.view')
                ? PenaltyCharge::with('driver')->visibleTo($me)->where('vehicle_id', $vehicle->id)->orderByDesc('issued_on')->orderByDesc('id')->limit(10)->get()
                : collect(),
            ...$this->fuel($vehicle),
        ]);
    }

    public function edit(Vehicle $vehicle): View
    {
        return view('fleet.form', ['vehicle' => $vehicle, 'people' => $this->people()]);
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->update($this->validated($request, $vehicle));
        CustomFields::save('vehicles', $vehicle, $request->input('custom', []));

        return redirect()->route('fleet.show', $vehicle)->with('status', 'Saved.');
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $vehicle->delete();

        return redirect()->route('fleet.index')->with('status', "Removed {$vehicle->registration}.");
    }

    /**
     * An odometer reading, which can't go backwards from the one before it or forwards past the one after.
     */
    public function storeReading(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'read_on' => ['required', 'date', 'before_or_equal:today'],
            'odometer' => ['required', 'integer', 'min:0', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['read_on.before_or_equal' => 'The reading can’t be in the future.']);

        $before = $vehicle->readings()->whereDate('read_on', '<=', $data['read_on'])->first();
        $after = $vehicle->readings()->reorder()->whereDate('read_on', '>', $data['read_on'])->orderBy('read_on')->first();
        if ($before !== null && $data['odometer'] < $before->odometer) {
            throw ValidationException::withMessages(['odometer' => "It read {$before->odometer} on {$before->read_on->format('j M Y')}, so it can’t be lower."]);
        }
        if ($after !== null && $data['odometer'] > $after->odometer) {
            throw ValidationException::withMessages(['odometer' => "It read {$after->odometer} on {$after->read_on->format('j M Y')}, so it can’t be higher."]);
        }

        $vehicle->readings()->create($data + ['user_id' => CurrentUser::get()->id]);

        return redirect()->route('fleet.show', $vehicle)->with('status', 'Reading saved: '.number_format($data['odometer']).'.');
    }

    /**
     * The last year of fill-ups with miles per gallon, and the fuel spend for
     * each of the last six months.
     *
     * @return array{fillUps: Collection<int, FuelFillUp>, mpg: array<int, float>, averageMpg: ?float, fuelByMonth: array<string, int>}
     */
    private function fuel(Vehicle $vehicle): array
    {
        $fillUps = $vehicle->fillUps()->with('user')->whereDate('filled_on', '>=', today()->subYear())->get();
        $mpg = FuelFillUp::milesPerGallon($fillUps);
        $fuelByMonth = [];
        foreach (range(5, 0) as $monthsAgo) {
            $month = today()->startOfMonth()->subMonths($monthsAgo);
            $fuelByMonth[$month->format('M Y')] = (int) $fillUps->filter(fn (FuelFillUp $fillUp): bool => $fillUp->filled_on->isSameMonth($month))->sum('cost_cents');
        }

        return [
            'fillUps' => $fillUps->take(15),
            'mpg' => $mpg,
            'averageMpg' => FuelFillUp::overallMilesPerGallon($fillUps),
            'fuelByMonth' => $fuelByMonth,
        ];
    }

    /**
     * @param  Collection<int, VehicleReading>  $readings  newest first
     */
    private function distanceSince(Collection $readings, CarbonInterface $since): ?int
    {
        $latest = $readings->first();
        $baseline = $readings->first(fn ($reading): bool => $reading->read_on->lt($since)) ?? $readings->last();

        return $latest === null || $baseline === null || $latest->is($baseline) ? null : $latest->odometer - $baseline->odometer;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Vehicle $vehicle): array
    {
        $request->merge(['registration' => ParkingPermit::normaliseRegistration((string) $request->input('registration'))]);

        return Arr::except($request->validate([
            ...CustomFields::rules('vehicles'),
            'registration' => ['required', 'string', 'min:2', 'max:12', Rule::unique(Vehicle::class, 'registration')->ignore($vehicle)],
            'make_model' => ['required', 'string', 'max:80'],
            'kind' => ['required', Rule::in(array_keys(Vehicle::KINDS))],
            'status' => ['required', Rule::in(array_keys(Vehicle::STATUSES))],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'mot_due_on' => ['nullable', 'date'],
            'service_due_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['registration.unique' => 'That vehicle is already on the fleet.'], CustomFields::attributes('vehicles')), 'custom');
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
