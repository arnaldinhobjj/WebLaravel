<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\DockBooking;
use App\Models\LoadingDock;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Loading dock slots for hauliers' deliveries and collections, a day at a
 * time, with goods in marking each vehicle on and off the dock.
 */
class DockController extends Controller
{
    public function index(Request $request): View
    {
        $day = $this->dayFrom((string) $request->query('date', '')) ?? CarbonImmutable::today();

        return view('docks.index', [
            'day' => $day,
            'days' => collect(range(-1, 13))->map(fn (int $offset): CarbonImmutable => CarbonImmutable::today()->addDays($offset)),
            'docks' => LoadingDock::with(['building', 'bookings' => fn ($query) => $query->overlapping($day, $day->addDay())->with('user:id,name')])->orderBy('name')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Book a slot. The dock row is locked while checking for a clash, so two
     * people booking the same time at once can't both get it.
     */
    public function book(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('booking', [
            'loading_dock_id' => ['required', 'integer', Rule::exists(LoadingDock::class, 'id')],
            'kind' => ['required', Rule::in(array_keys(DockBooking::KINDS))],
            'haulier' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i', 'after:from'],
        ], ['to.after' => 'It has to end after it starts.']);

        $startsAt = CarbonImmutable::parse("{$data['date']} {$data['from']}");
        $endsAt = CarbonImmutable::parse("{$data['date']} {$data['to']}");
        $fail = fn (string $field, string $message) => throw ValidationException::withMessages([$field => $message])->errorBag('booking');
        if ($startsAt->isPast()) {
            $fail('from', 'That time has already gone.');
        }
        if ($startsAt->gt(CarbonImmutable::today()->addDays(DockBooking::BOOK_AHEAD_DAYS + 1))) {
            $fail('date', 'Slots can be booked up to '.DockBooking::BOOK_AHEAD_DAYS.' days ahead.');
        }
        if ($startsAt->minute % DockBooking::STEP_MINUTES !== 0 || $endsAt->minute % DockBooking::STEP_MINUTES !== 0) {
            $fail('from', 'Use times on the quarter hour, such as 09:00 or 09:15.');
        }
        if ($startsAt->diffInMinutes($endsAt) > DockBooking::MAX_HOURS * 60) {
            $fail('to', 'Book at most '.DockBooking::MAX_HOURS.' hours at a time.');
        }

        $booking = DB::connection((new LoadingDock)->getConnectionName())->transaction(function () use ($data, $startsAt, $endsAt, $fail): DockBooking {
            $dock = LoadingDock::whereKey($data['loading_dock_id'])->lockForUpdate()->firstOrFail();
            if ($dock->out_of_use) {
                $fail('loading_dock_id', "{$dock->name} is out of use.");
            }
            $clash = $dock->bookings()->overlapping($startsAt, $endsAt)->first();
            if ($clash !== null) {
                $fail('from', "{$dock->name} is booked {$clash->timeRange()} for {$clash->haulier}.");
            }

            return $dock->bookings()->create([
                'kind' => $data['kind'], 'haulier' => $data['haulier'], 'reference' => $data['reference'] ?? null,
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'user_id' => CurrentUser::get()->id,
            ]);
        });

        return redirect()->route('docks.index', ['date' => $data['date']])
            ->with('status', "Booked {$booking->dock->name} {$booking->timeRange()} on {$startsAt->format('D j M')} for {$booking->haulier}.");
    }

    /**
     * Goods in marks a vehicle arriving on the dock, then leaving it.
     */
    public function arrive(DockBooking $booking): RedirectResponse
    {
        $changed = DockBooking::whereKey($booking->id)->whereNull('arrived_at')->update(['arrived_at' => now()]);

        return back()->with('status', $changed ? "{$booking->haulier} is on {$booking->dock->name}." : 'Already marked as arrived.');
    }

    public function depart(DockBooking $booking): RedirectResponse
    {
        $changed = DockBooking::whereKey($booking->id)->whereNotNull('arrived_at')->whereNull('departed_at')->update(['departed_at' => now()]);

        return back()->with('status', $changed ? "{$booking->haulier} has left {$booking->dock->name}." : 'Mark it arrived first.');
    }

    /**
     * Whoever booked it, or goods in, can cancel a slot that hasn't started.
     */
    public function cancel(DockBooking $booking): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($booking->user_id === $me->id || $me->can('docks.edit'), 403);
        if ($booking->arrived_at !== null) {
            return back()->with('status', 'The vehicle has already arrived.');
        }

        $booking->delete();

        return back()->with('status', "Cancelled {$booking->haulier} on {$booking->dock->name}.");
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('dock', [
            'name' => ['required', 'string', 'max:60', Rule::unique(LoadingDock::class, 'name')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
        ], ['name.unique' => 'There is already a dock with that name.']);

        LoadingDock::create($data);

        return back()->with('status', "Added {$data['name']}.");
    }

    /**
     * Take a dock out of use (keeping its bookings, which goods in can move)
     * or put it back.
     */
    public function toggle(LoadingDock $dock): RedirectResponse
    {
        $dock->update(['out_of_use' => ! $dock->out_of_use]);
        $upcoming = $dock->out_of_use ? $dock->bookings()->where('starts_at', '>', now())->whereNull('arrived_at')->count() : 0;

        return back()->with('status', $dock->out_of_use
            ? "{$dock->name} is out of use.".($upcoming ? " It still has {$upcoming} ".str('booking')->plural($upcoming).' to move.' : '')
            : "{$dock->name} can be booked again.");
    }

    private function dayFrom(string $date): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $date) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
