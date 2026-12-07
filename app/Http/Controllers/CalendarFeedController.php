<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\IcsCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * A private calendar subscription link: a person's shifts, approved leave and
 * room bookings as an .ics feed that calendar apps refresh by themselves.
 */
class CalendarFeedController extends Controller
{
    /** How far back and ahead the feed reaches, in days. */
    public const DAYS_BACK = 30;

    public const DAYS_AHEAD = 365;

    /**
     * The feed itself. The link is the only key, so it works without signing in.
     */
    public function show(string $token): Response
    {
        $person = User::where('calendar_token', $token)->first();
        abort_if($person === null, 404);

        $from = today()->subDays(self::DAYS_BACK);
        $to = today()->addDays(self::DAYS_AHEAD);
        $calendar = new IcsCalendar("Fort Vale: {$person->name}");
        $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'fortvale';

        if ($person->can('shifts.view')) {
            Shift::where('user_id', $person->id)->where('starts_at', '>=', $from)->where('starts_at', '<', $to)->orderBy('starts_at')->get()
                ->each(fn (Shift $shift) => $calendar->timed("shift-{$shift->id}@{$host}", $shift->position ? "Shift: {$shift->position}" : 'Shift', $shift->starts_at, $shift->ends_at,
                    url: route('shifts.index', ['week' => $shift->starts_at->copy()->startOfWeek()->toDateString()])));
        }

        if ($person->can('leave.view')) {
            LeaveRequest::approvedBetween($from, $to)->where('user_id', $person->id)->orderBy('starts_on')->get()
                ->each(fn (LeaveRequest $leave) => $calendar->allDay("leave-{$leave->id}@{$host}", $leave->typeLabel(), $leave->starts_on, $leave->ends_on, route('leave.index')));
        }

        if ($person->can('rooms.view')) {
            RoomBooking::where('user_id', $person->id)->overlapping($from, $to)->with('room:id,name')->orderBy('starts_at')->get()
                ->each(fn (RoomBooking $booking) => $calendar->timed("room-booking-{$booking->id}@{$host}", $booking->title, $booking->starts_at, $booking->ends_at,
                    $booking->room?->name, route('rooms.index', ['date' => $booking->starts_at->toDateString()])));
        }

        return response($calendar->render(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="fortvale.ics"',
            'Cache-Control' => 'private, max-age=900',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Makes a new link, which stops the old one working.
     */
    public function reset(): RedirectResponse
    {
        $me = CurrentUser::get();
        $hadOne = $me->calendar_token !== null;
        $me->forceFill(['calendar_token' => Str::random(48)])->save();

        return redirect()->to(route('calendar.index').'#subscribe')
            ->with('status', $hadOne ? 'New link made. The old one no longer works, so subscribe again with this one.' : 'Your subscription link is ready.');
    }

    public function destroy(): RedirectResponse
    {
        CurrentUser::get()->forceFill(['calendar_token' => null])->save();

        return redirect()->to(route('calendar.index').'#subscribe')->with('status', 'Your subscription link is turned off.');
    }
}
