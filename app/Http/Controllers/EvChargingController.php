<?php

namespace App\Http\Controllers;

use App\Models\EvCharger;
use App\Models\EvChargerBooking;
use App\Models\User;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Booking the car park's EV chargers: a slot of a few hours, one a day
 * each, so everyone who needs to charge gets a turn.
 */
class EvChargingController extends Controller
{
    public function index(Request $request): View
    {
        $today = CarbonImmutable::today();
        $day = $today;
        $date = (string) $request->query('date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $chosen = CarbonImmutable::createFromFormat('!Y-m-d', $date);
            $day = $chosen && $chosen->betweenIncluded($today, $today->addDays(EvChargerBooking::BOOK_AHEAD_DAYS)) ? $chosen : $today;
        }

        return view('ev-charging.index', [
            'day' => $day,
            'days' => collect(range(0, EvChargerBooking::BOOK_AHEAD_DAYS))->map(fn (int $offset): CarbonImmutable => $today->addDays($offset)),
            'chargers' => EvCharger::with(['bookings' => fn ($query) => $query->overlapping($day, $day->addDay())->with('user:id,name')])->orderBy('name')->get(),
            'mine' => EvChargerBooking::where('user_id', CurrentUser::get()->id)->where('ends_at', '>', now())->with('charger')->orderBy('starts_at')->get(),
        ]);
    }

    /**
     * Books a slot. The person booking is locked while their slots that day
     * are counted, so two bookings sent at once can't both be their one a
     * day; the charger is locked while checking for a clash, so two people
     * can't book the same charger for the same time.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ev_charger_id' => ['required', 'integer', Rule::exists(EvCharger::class, 'id')],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'registration' => ['nullable', 'string', 'max:12'],
        ], ['ends_at.after' => 'It has to end after it starts.']);

        $startsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['starts_at']);
        $endsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['ends_at']);
        if ($startsAt->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['starts_at' => 'That time has already gone.']);
        }
        if ($startsAt->gte(CarbonImmutable::today()->addDays(EvChargerBooking::BOOK_AHEAD_DAYS + 1))) {
            throw ValidationException::withMessages(['starts_at' => 'Chargers can be booked up to '.EvChargerBooking::BOOK_AHEAD_DAYS.' days ahead.']);
        }
        if ($startsAt->diffInMinutes($endsAt) > EvChargerBooking::MAX_HOURS * 60) {
            throw ValidationException::withMessages(['ends_at' => 'Book a charger for at most '.EvChargerBooking::MAX_HOURS.' hours, so everyone gets a turn.']);
        }
        $me = CurrentUser::get();

        $booking = DB::connection((new EvCharger)->getConnectionName())->transaction(function () use ($data, $startsAt, $endsAt, $me): EvChargerBooking {
            User::whereKey($me->id)->lockForUpdate()->first();
            $charger = EvCharger::whereKey($data['ev_charger_id'])->lockForUpdate()->firstOrFail();
            if ($charger->out_of_use) {
                throw ValidationException::withMessages(['ev_charger_id' => "{$charger->name} is out of use."]);
            }
            $sameDay = EvChargerBooking::where('user_id', $me->id)->where('starts_at', '>=', $startsAt->startOfDay())->where('starts_at', '<', $startsAt->startOfDay()->addDay())->count();
            if ($sameDay >= EvChargerBooking::PER_DAY) {
                throw ValidationException::withMessages(['starts_at' => 'You already have a slot on '.$startsAt->format('D j M').'. One a day, so everyone gets a turn.']);
            }
            $clash = $charger->bookings()->overlapping($startsAt, $endsAt)->with('user:id,name')->first();
            if ($clash !== null) {
                throw ValidationException::withMessages(['starts_at' => "{$charger->name} is booked by {$clash->user->name}, {$clash->when()}."]);
            }

            return $charger->bookings()->create([
                'user_id' => $me->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'registration' => filled($data['registration'] ?? null) ? strtoupper(trim($data['registration'])) : null,
            ]);
        });

        return redirect()->route('ev-charging.index', ['date' => $startsAt->toDateString()])
            ->with('status', "Booked {$booking->charger->name}, {$booking->when()}. Please move your car when your slot ends.");
    }

    /**
     * Whoever booked it, or someone who manages the chargers, can cancel a
     * slot that hasn't finished.
     */
    public function destroy(EvChargerBooking $evChargerBooking): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($evChargerBooking->user_id === $me->id || $me->hasPermission('ev_charging.edit'), 403);
        if ($evChargerBooking->ends_at->isPast()) {
            return back()->with('status', 'That slot has finished.');
        }

        $evChargerBooking->delete();

        return back()->with('status', "Cancelled {$evChargerBooking->charger->name}, {$evChargerBooking->when()}.");
    }

    public function storeCharger(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('charger', [
            'name' => ['required', 'string', 'max:80', Rule::unique(EvCharger::class, 'name')],
            'location' => ['nullable', 'string', 'max:120'],
            'power_kw' => ['nullable', 'numeric', 'min:1', 'max:400'],
        ], ['name.unique' => 'There is already a charger with that name.']);

        $charger = EvCharger::create(['name' => trim($data['name']), 'location' => filled($data['location'] ?? null) ? trim($data['location']) : null, 'power_kw' => $data['power_kw'] ?? null]);

        return back()->with('status', "Added {$charger->name}.");
    }

    /**
     * Takes a charger out of use (it can't be booked; its future slots are
     * kept so people can see them and rebook) or puts it back.
     */
    public function toggleCharger(EvCharger $evCharger): RedirectResponse
    {
        $evCharger->update(['out_of_use' => ! $evCharger->out_of_use]);

        return back()->with('status', $evCharger->out_of_use ? "{$evCharger->name} is out of use." : "{$evCharger->name} is back in use.");
    }
}
