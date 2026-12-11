<?php

namespace App\Http\Controllers;

use App\Models\AccessReview;
use App\Models\ChangeRequest;
use App\Models\DeskBooking;
use App\Models\EvChargerBooking;
use App\Models\EventSignup;
use App\Models\LeaveRequest;
use App\Models\OnCallWeek;
use App\Models\OneToOne;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\User;
use App\Models\VehicleBooking;
use App\Support\CurrentUser;
use App\Support\IcsCalendar;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * A private calendar subscription link: a person's shifts, approved leave,
 * room, desk, pool car and charger bookings, on-call weeks, events they are
 * going to, their next one-to-ones (and their team's), access reviews they
 * must do and the change windows they asked for, as an .ics feed that
 * calendar apps refresh by themselves.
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
        $person = User::forCalendarToken($token);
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

        $this->addBookings($calendar, $person, $from, $to, $host);
        $this->addDuties($calendar, $person, $from, $to, $host);

        return response($calendar->render(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="fortvale.ics"',
            'Cache-Control' => 'private, max-age=900',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Desks, pool cars and charger slots they booked, and events they are going to.
     */
    private function addBookings(IcsCalendar $calendar, User $person, CarbonInterface $from, CarbonInterface $to, string $host): void
    {
        if ($person->can('desks.book')) {
            DeskBooking::whereBelongsTo($person)->whereBetween('booked_on', [$from->toDateString(), $to->toDateString()])->with('desk:id,code')->orderBy('booked_on')->get()
                ->each(fn (DeskBooking $booking) => $calendar->allDay("desk-booking-{$booking->id}@{$host}", 'Desk '.($booking->desk?->code ?? ''), $booking->booked_on, $booking->booked_on,
                    route('desks.index', ['date' => $booking->booked_on->toDateString()])));
        }

        if ($person->can('fleet.book')) {
            VehicleBooking::whereBelongsTo($person)->overlapping($from, $to)->with('vehicle:id,registration,make_model')->orderBy('starts_at')->get()
                ->each(fn (VehicleBooking $booking) => $calendar->timed("vehicle-booking-{$booking->id}@{$host}", 'Pool car: '.($booking->vehicle?->label() ?? 'vehicle'), $booking->starts_at, $booking->ends_at,
                    url: route('pool-vehicles.index', ['date' => $booking->starts_at->toDateString()])));
        }

        if ($person->can('ev_charging.view')) {
            EvChargerBooking::whereBelongsTo($person)->overlapping($from, $to)->with('charger:id,name,location')->orderBy('starts_at')->get()
                ->each(fn (EvChargerBooking $booking) => $calendar->timed("ev-booking-{$booking->id}@{$host}", 'Charging: '.($booking->charger?->name ?? 'charger'), $booking->starts_at, $booking->ends_at,
                    $booking->charger?->location, route('ev-charging.index', ['date' => $booking->starts_at->toDateString()])));
        }

        if ($person->can('events.view')) {
            EventSignup::whereBelongsTo($person)->where('status', 'going')
                ->whereHas('event', fn ($query) => $query->whereNull('cancelled_at')->where('starts_at', '>=', $from)->where('starts_at', '<', $to))
                ->with('event')->get()
                ->each(fn (EventSignup $signup) => $calendar->timed("event-{$signup->event->id}-{$person->id}@{$host}", $signup->event->title, $signup->event->starts_at, $signup->event->ends_at ?? $signup->event->starts_at->copy()->addHour(),
                    $signup->event->location, route('events.show', $signup->event)));
        }
    }

    /**
     * On-call weeks, one-to-ones, access reviews and change windows.
     */
    private function addDuties(IcsCalendar $calendar, User $person, CarbonInterface $from, CarbonInterface $to, string $host): void
    {
        if ($person->can('on_call.view')) {
            OnCallWeek::whereBelongsTo($person)->whereBetween('week_starting', [$from->copy()->subDays(6)->toDateString(), $to->toDateString()])->orderBy('week_starting')->get()
                ->each(fn (OnCallWeek $week) => $calendar->allDay("on-call-{$week->id}@{$host}", 'On call', $week->week_starting, $week->week_starting->copy()->addDays(6), route('on-call.index')));
        }

        if ($person->can('appraisals.view')) {
            User::with('lastMeeting')->where(fn ($query) => $query->whereKey($person->id)->orWhere('manager_id', $person->id))->get(['id', 'name', 'manager_id'])
                ->each(function (User $someone) use ($calendar, $person, $from, $to, $host) {
                    $next = OneToOne::nextOneToOneOn($someone);
                    if ($next !== null && $next->betweenIncluded($from, $to)) {
                        $calendar->allDay("one-to-one-{$someone->id}-{$next->format('Ymd')}@{$host}", $someone->is($person) ? 'One-to-one with your manager' : "One-to-one with {$someone->name}", $next, $next, route('appraisals.show', $someone));
                    }
                });
        }

        AccessReview::where('reviewer_id', $person->id)->where('status', 'open')->whereBetween('due_on', [$from->toDateString(), $to->toDateString()])->get()
            ->each(fn (AccessReview $review) => $calendar->allDay("access-review-{$review->id}-{$review->due_on->format('Ymd')}@{$host}", "Access review due: {$review->system}", $review->due_on, $review->due_on, route('access-reviews.show', $review)));

        if ($person->can('changes.view')) {
            ChangeRequest::where('requested_by_id', $person->id)->overlapping($from, $to)->orderBy('starts_at')->get()
                ->each(fn (ChangeRequest $change) => $calendar->timed("change-{$change->id}@{$host}", ($change->status === 'pending' ? 'Change (waiting for approval): ' : 'Change: ').$change->title, $change->starts_at, $change->ends_at,
                    $change->system, route('changes.show', $change)));
        }
    }

    /**
     * Makes a new link, which stops the old one working. Only a hash of the
     * token is kept, so the link is shown this once.
     */
    public function reset(): RedirectResponse
    {
        $me = CurrentUser::get();
        $hadOne = $me->calendar_token !== null;
        $token = $me->newCalendarToken();

        return redirect()->to(route('calendar.index').'#subscribe')
            ->with('calendar_feed_url', route('calendar.feed', $token))
            ->with('status', $hadOne ? 'New link made. The old one no longer works, so subscribe again with this one.' : 'Your subscription link is ready.');
    }

    public function destroy(): RedirectResponse
    {
        CurrentUser::get()->forceFill(['calendar_token' => null])->save();

        return redirect()->to(route('calendar.index').'#subscribe')->with('status', 'Your subscription link is turned off.');
    }
}
