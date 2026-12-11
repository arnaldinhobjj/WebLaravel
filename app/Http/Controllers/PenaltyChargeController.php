<?php

namespace App\Http\Controllers;

use App\Models\PenaltyCharge;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Penalty charges: parking tickets, fixed penalties and unpaid tolls sent
 * for company vehicles, who was driving, paying before the discount ends,
 * and appeals. Drivers see the ones they were driving for.
 */
class PenaltyChargeController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = (string) $request->query('tab');
        $tab = array_key_exists($tab, PenaltyCharge::TABS) ? $tab : 'open';
        $vehicle = $me->hasPermission('fleet.view') ? Vehicle::find($request->integer('vehicle') ?: null) : null;
        $onlyVehicle = fn (Builder $query, Vehicle $vehicle): Builder => $query->where('vehicle_id', $vehicle->id);
        $open = PenaltyCharge::visibleTo($me)->where('status', 'open')->when($vehicle, $onlyVehicle)->get();

        return view('penalty-charges.index', [
            'charges' => PenaltyCharge::with(['vehicle', 'driver'])->visibleTo($me)->inTab($tab)->when($vehicle, $onlyVehicle)
                ->orderByDesc('issued_on')->orderByDesc('id')->paginate(25)->withQueryString(),
            'tab' => $tab,
            'vehicle' => $vehicle,
            'toPayCents' => $open->sum(fn (PenaltyCharge $charge): int => $charge->amountDueCents()),
            'openCount' => $open->count(),
            'discountEnding' => $open->filter->discountEndingSoon()->count(),
            'paidThisYearCents' => (int) PenaltyCharge::visibleTo($me)->where('status', 'paid')->whereYear('paid_on', today()->year)->when($vehicle, $onlyVehicle)->sum('paid_cents'),
        ]);
    }

    public function create(): View
    {
        return view('penalty-charges.form', ['charge' => new PenaltyCharge(['kind' => 'council', 'issued_on' => today(), 'status' => 'open']), ...$this->choices()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $charge = PenaltyCharge::create([...$this->validated($request), 'recorded_by_id' => CurrentUser::get()->id]);
        $this->tellDriver($charge);

        return redirect()->route('penalty-charges.index')->with('status', "Recorded {$charge->reference} for {$charge->registration}.");
    }

    public function edit(PenaltyCharge $penaltyCharge): View
    {
        return view('penalty-charges.form', ['charge' => $penaltyCharge, ...$this->choices()]);
    }

    public function update(Request $request, PenaltyCharge $penaltyCharge): RedirectResponse
    {
        $driverBefore = $penaltyCharge->driver_id;
        $penaltyCharge->update($this->validated($request));
        if ($penaltyCharge->driver_id !== $driverBefore) {
            $this->tellDriver($penaltyCharge);
        }

        return redirect()->route('penalty-charges.index', ['tab' => $penaltyCharge->isOpen() ? 'open' : 'all'])->with('status', 'Saved.');
    }

    /**
     * Rings the bell for whoever was driving, unless they recorded it.
     */
    private function tellDriver(PenaltyCharge $charge): void
    {
        $driver = $charge->driver;
        if ($driver === null || $driver->id === CurrentUser::get()->id) {
            return;
        }

        $driver->notify(new DueDateReminder(
            "Penalty charge for {$charge->registration}",
            "{$charge->offence}, {$charge->issued_on->format('j M Y')}".($charge->location ? " at {$charge->location}" : '').'. You were down as driving.',
            route('penalty-charges.index', [], false),
        ));
    }

    /**
     * @return array{vehicles: mixed, people: mixed}
     */
    private function choices(): array
    {
        return ['vehicles' => Vehicle::orderBy('registration')->get(['id', 'registration', 'make_model']), 'people' => User::orderBy('name')->get(['id', 'name'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $money = ['nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/'];
        $data = $request->validate([
            'vehicle_id' => ['nullable', 'integer', Rule::exists(Vehicle::class, 'id')],
            'registration' => ['nullable', 'string', 'max:12', 'required_without:vehicle_id'],
            'kind' => ['required', Rule::in(array_keys(PenaltyCharge::KINDS))],
            'issuer' => ['required', 'string', 'max:120'],
            'reference' => ['required', 'string', 'max:40'],
            'issued_on' => ['required', 'date', 'before_or_equal:today'],
            'offence' => ['required', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:150'],
            'amount' => ['required', ...array_slice($money, 1)],
            'discounted' => $money,
            'discount_until' => ['nullable', 'date', 'required_with:discounted', 'after_or_equal:issued_on'],
            'due_on' => ['nullable', 'date', 'after_or_equal:issued_on'],
            'driver_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'status' => ['required', Rule::in(array_keys(PenaltyCharge::STATUSES))],
            'paid_on' => ['nullable', 'date', 'required_if:status,paid', 'before_or_equal:today'],
            'paid' => [...$money, 'required_if:status,paid'],
            'recharged' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'registration.required_without' => 'Pick the vehicle or type the registration on the notice.',
            'amount.regex' => 'Give the amount in pounds, e.g. 70 or 70.00.',
            'discounted.regex' => 'Give the amount in pounds, e.g. 35 or 35.00.',
            'paid.regex' => 'Give the amount in pounds, e.g. 35 or 35.00.',
            'discount_until.required_with' => 'Say until when the discount applies.',
            'paid_on.required_if' => 'Say when it was paid.',
            'paid.required_if' => 'Say how much was paid.',
        ]);
        $amount = PurchaseOrder::parseCents($data['amount']);
        $discounted = filled($data['discounted'] ?? null) ? PurchaseOrder::parseCents($data['discounted']) : null;
        if ($discounted !== null && $discounted >= $amount) {
            throw ValidationException::withMessages(['discounted' => 'The discounted amount has to be less than the full amount.']);
        }
        $vehicle = isset($data['vehicle_id']) ? Vehicle::find($data['vehicle_id']) : null;
        $paid = $data['status'] === 'paid';

        return [
            'vehicle_id' => $vehicle?->id,
            'registration' => $vehicle?->registration ?? strtoupper(str_replace(' ', '', trim((string) $data['registration']))),
            'kind' => $data['kind'],
            'issuer' => trim($data['issuer']),
            'reference' => trim($data['reference']),
            'issued_on' => $data['issued_on'],
            'offence' => trim($data['offence']),
            'location' => filled($data['location'] ?? null) ? trim($data['location']) : null,
            'amount_cents' => $amount,
            'discounted_cents' => $discounted,
            'discount_until' => $discounted !== null ? $data['discount_until'] : null,
            'due_on' => $data['due_on'] ?? null,
            'driver_id' => $data['driver_id'] ?? null,
            'status' => $data['status'],
            'paid_on' => $paid ? $data['paid_on'] : null,
            'paid_cents' => $paid ? PurchaseOrder::parseCents($data['paid']) : null,
            'recharged' => (bool) ($data['recharged'] ?? false),
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ];
    }
}
