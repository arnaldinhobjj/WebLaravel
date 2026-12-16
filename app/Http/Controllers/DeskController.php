<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\FloorPlan;
use App\Support\AppUrl;
use App\Support\CurrentUser;
use App\Support\DeskRelease;
use App\Support\QrCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Hot desks: pick a day, see which desks are free, and book one.
 */
class DeskController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $day = $this->dayFrom((string) $request->string('date')) ?? today();

        return view('desks.index', [
            'day' => $day,
            'desks' => Desk::with('building')->orderBy('code')->get(),
            'bookings' => DeskBooking::with('user')->whereDate('booked_on', $day)->get()->keyBy('desk_id'),
            'mine' => DeskBooking::with('desk')->where('user_id', $me->id)->whereDate('booked_on', '>=', today())->orderBy('booked_on')->get(),
            'days' => collect(range(0, Desk::BOOK_AHEAD_DAYS))->map(fn (int $offset): Carbon => today()->addDays($offset))->reject->isWeekend()->values(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'releaseAt' => DeskRelease::time(),
        ]);
    }

    /**
     * The page a desk's QR code opens: check in to your booking, or take the desk if it's free today.
     */
    public function here(Desk $desk): View
    {
        $booking = $desk->bookings()->with('user')->whereDate('booked_on', today())->first();

        return view('desks.here', [
            'desk' => $desk->load('building'),
            'booking' => $booking,
            'mineElsewhere' => $booking?->user_id === CurrentUser::get()->id ? null : DeskBooking::with('desk')->where('user_id', CurrentUser::get()->id)->whereDate('booked_on', today())->first(),
            'qr' => CurrentUser::get()->can('desks.edit') ? QrCode::svg(AppUrl::route('desks.here', ['desk' => $desk]), 200) : null,
            'releaseAt' => DeskRelease::time(),
        ]);
    }

    /**
     * Check in to your own booking, on its day.
     */
    public function checkIn(DeskBooking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === CurrentUser::get()->id, 403);
        if (! $booking->booked_on->isToday()) {
            return back()->withErrors(['date' => 'You can check in on the day of your booking.']);
        }
        DeskBooking::whereKey($booking->id)->whereNull('checked_in_at')->update(['checked_in_at' => now(), 'updated_at' => now()]);

        return back()->with('status', "Checked in to {$booking->desk->code}.");
    }

    /**
     * When bookings nobody checked in to are freed.
     */
    public function saveRelease(Request $request): RedirectResponse
    {
        $data = $request->validate(['release_at' => ['nullable', Rule::in(DeskRelease::TIMES)]]);
        DeskRelease::save($data['release_at'] ?? null);

        return back()->with('status', DeskRelease::time()
            ? 'Desks nobody has checked in to by '.DeskRelease::time().' are freed for others.'
            : 'Booked desks are kept all day, checked in or not.');
    }

    public function book(Request $request, Desk $desk): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(Desk::BOOK_AHEAD_DAYS)->toDateString()],
        ], ['date.after_or_equal' => 'That day has gone.', 'date.before_or_equal' => 'Desks can be booked up to '.Desk::BOOK_AHEAD_DAYS.' days ahead.']);

        abort_if($desk->out_of_use, 422, 'This desk is out of use.');
        $me = CurrentUser::get();
        $day = Carbon::parse($data['date'])->startOfDay();

        if ($day->isWeekend()) {
            return back()->withErrors(['date' => 'Desks can’t be booked at weekends.']);
        }

        if (DeskBooking::where('user_id', $me->id)->whereDate('booked_on', $day)->exists()) {
            return back()->withErrors(['date' => 'You already have a desk that day; cancel it first.']);
        }

        try {
            // Booked at the desk itself: they're here.
            DeskBooking::create(['desk_id' => $desk->id, 'user_id' => $me->id, 'booked_on' => $day])
                ->forceFill(['checked_in_at' => $request->boolean('here') && $day->isToday() ? now() : null])->save();
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['date' => "Someone has just booked {$desk->code} for that day."]);
        }

        if ($request->boolean('here')) {
            return redirect()->route('desks.here', $desk)->with('status', "Booked and checked in to {$desk->code}.");
        }

        // Booked from a floor plan: back to the plan.
        $plan = $request->integer('floor_plan') ? FloorPlan::find($request->integer('floor_plan')) : null;
        $back = $plan ? route('floor-plans.show', ['floorPlan' => $plan, 'date' => $day->toDateString()]) : route('desks.index', ['date' => $day->toDateString()]);

        return redirect($back)->with('status', "Booked {$desk->code} for {$day->format('l j M')}.");
    }

    /**
     * Cancel your own booking; desk managers can cancel anyone's.
     */
    public function cancel(DeskBooking $booking): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($booking->user_id === $me->id || $me->can('desks.edit'), 403);
        $booking->delete();

        return back()->with('status', "Cancelled {$booking->desk->code} on {$booking->booked_on->format('D j M')}.");
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(Desk::class, 'code')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'area' => ['nullable', 'string', 'max:60'],
            'features' => ['nullable', 'string', 'max:120'],
        ], ['code.unique' => 'There is already a desk with that code.', 'code.regex' => 'Use letters, numbers and dashes only.']);

        $desk = Desk::create($data);

        return back()->with('status', "Added desk {$desk->code}.");
    }

    /**
     * Take a desk out of use, or bring it back. Taking it out cancels its
     * future bookings.
     */
    public function toggle(Desk $desk): RedirectResponse
    {
        $desk->update(['out_of_use' => ! $desk->out_of_use]);
        $cancelled = $desk->out_of_use ? $desk->bookings()->whereDate('booked_on', '>=', today())->delete() : 0;

        return back()->with('status', $desk->out_of_use
            ? "{$desk->code} is out of use.".($cancelled > 0 ? " Cancelled {$cancelled} ".str('booking')->plural($cancelled).'.' : '')
            : "{$desk->code} can be booked again.");
    }

    private function dayFrom(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $day = Carbon::parse($value)->startOfDay();

        return $day->betweenIncluded(today(), today()->addDays(Desk::BOOK_AHEAD_DAYS)) ? $day : null;
    }
}
