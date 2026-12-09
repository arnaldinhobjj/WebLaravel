<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Models\VehicleBooking;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Booking pool vehicles: fleet vehicles in use with no usual driver.
 */
class PoolVehicleController extends Controller
{
    public function index(Request $request): View
    {
        $day = CarbonImmutable::today();
        $date = (string) $request->query('date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $chosen = CarbonImmutable::createFromFormat('!Y-m-d', $date);
            $day = $chosen && $chosen->betweenIncluded($day, $day->addDays(VehicleBooking::BOOK_AHEAD_DAYS)) ? $chosen : $day;
        }
        $me = CurrentUser::get();

        return view('pool-vehicles.index', [
            'day' => $day,
            'days' => collect(range(0, 13))->map(fn (int $offset): CarbonImmutable => CarbonImmutable::today()->addDays($offset)),
            'vehicles' => Vehicle::pool()->with(['bookings' => fn ($query) => $query->overlapping($day, $day->addDay())->with('user:id,name')])->orderBy('registration')->get(),
            'mine' => VehicleBooking::whereBelongsTo($me)->where('ends_at', '>', now())->with('vehicle')->orderBy('starts_at')->get(),
        ]);
    }

    /**
     * Book a pool vehicle. The vehicle row is locked while checking for a
     * clash, so two people can't book the same vehicle for the same time.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'integer', Rule::exists(Vehicle::class, 'id')],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'purpose' => ['required', 'string', 'max:160'],
        ], ['ends_at.after' => 'It has to end after it starts.']);

        $startsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['starts_at']);
        $endsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['ends_at']);
        if ($startsAt->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['starts_at' => 'That time has already gone.']);
        }
        if ($startsAt->gt(CarbonImmutable::today()->addDays(VehicleBooking::BOOK_AHEAD_DAYS + 1))) {
            throw ValidationException::withMessages(['starts_at' => 'Pool vehicles can be booked up to '.VehicleBooking::BOOK_AHEAD_DAYS.' days ahead.']);
        }
        if ($startsAt->diffInMinutes($endsAt) > VehicleBooking::MAX_HOURS * 60) {
            throw ValidationException::withMessages(['ends_at' => 'Book a pool vehicle for at most '.VehicleBooking::MAX_HOURS.' hours.']);
        }

        $booking = DB::connection((new Vehicle)->getConnectionName())->transaction(function () use ($data, $startsAt, $endsAt): VehicleBooking {
            $vehicle = Vehicle::whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
            if ($vehicle->user_id !== null || $vehicle->status !== 'active') {
                throw ValidationException::withMessages(['vehicle_id' => "{$vehicle->registration} isn’t a pool vehicle."]);
            }
            $clash = $vehicle->bookings()->overlapping($startsAt, $endsAt)->with('user:id,name')->first();
            if ($clash !== null) {
                throw ValidationException::withMessages(['starts_at' => "{$vehicle->registration} is booked by {$clash->user->name}, {$clash->when()}."]);
            }

            return $vehicle->bookings()->create(['user_id' => CurrentUser::get()->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'purpose' => $data['purpose']]);
        });

        return redirect()->route('pool-vehicles.index', ['date' => $startsAt->toDateString()])
            ->with('status', "Booked {$booking->vehicle->registration}, {$booking->when()}. Do a walkaround check before you drive.");
    }

    /**
     * Whoever booked it, or someone who edits the fleet, can cancel a booking
     * that hasn't finished.
     */
    public function destroy(VehicleBooking $booking): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($booking->user_id === $me->id || $me->can('fleet.edit'), 403);
        if ($booking->ends_at->isPast()) {
            return back()->with('status', 'That booking has finished.');
        }

        $booking->delete();

        return back()->with('status', "Cancelled {$booking->vehicle->registration}, {$booking->when()}.");
    }
}
