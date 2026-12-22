<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomBooking;
use App\Support\AppUrl;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The screen outside a meeting room: free or busy, until when, and what's
 * next today. No sign-in; the room's secret link is the key, so it shows
 * only this room's bookings, by title, or as just "Booked" if the room
 * keeps titles private.
 */
class RoomDisplayController extends Controller
{
    /** How many of today's later bookings the screen lists. */
    public const UPCOMING = 4;

    public function show(string $token): View
    {
        $room = Room::with('building')->where('display_token', hash('sha256', $token))->firstOrFail();
        $today = $room->bookings()->where('starts_at', '<', today()->addDay())->where('ends_at', '>', now())->orderBy('starts_at')->get($room->display_hides_titles ? ['id', 'room_id', 'starts_at', 'ends_at'] : ['id', 'room_id', 'title', 'starts_at', 'ends_at']);
        $current = $today->first(fn (RoomBooking $booking): bool => $booking->starts_at->lte(now()));

        return view('rooms.display', [
            'room' => $room,
            'current' => $current,
            // Back-to-back bookings: busy until the last one ends.
            'busyUntil' => $current ? $this->endOfRun($today, $current) : null,
            'upcoming' => $today->reject(fn (RoomBooking $booking): bool => $booking->is($current))->take(self::UPCOMING)->values(),
        ]);
    }

    /**
     * Makes a new display link for the room (the old one stops working) and shows it once.
     */
    public function setUp(Room $room): RedirectResponse
    {
        $token = Str::random(48);
        $room->forceFill(['display_token' => hash('sha256', $token)])->save();

        return redirect()->route('rooms.edit', $room)
            ->with('display_link', AppUrl::route('rooms.display', ['token' => $token]))
            ->with('status', 'Display link made. Open it on the screen now: it won’t be shown again.');
    }

    public function turnOff(Room $room): RedirectResponse
    {
        $room->forceFill(['display_token' => null])->save();

        return redirect()->route('rooms.edit', $room)->with('status', "{$room->name}’s display link no longer works.");
    }

    /**
     * @param  Collection<int, RoomBooking>  $bookings  in start order
     */
    private function endOfRun(Collection $bookings, RoomBooking $current): Carbon
    {
        $until = $current->ends_at;
        foreach ($bookings as $booking) {
            if ($booking->starts_at->gt($until)) {
                break;
            }
            if ($booking->ends_at->gt($until)) {
                $until = $booking->ends_at;
            }
        }

        return $until;
    }
}
