<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Rooms: a day at a time, every room with its bookings. Anyone who may book
 * takes a free slot; people who keep the list add and change rooms.
 */
class RoomController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $day = $this->day((string) $request->string('date'));

        return view('rooms.index', [
            'day' => $day,
            'rooms' => Room::with(['building', 'bookings' => fn ($query) => $query->overlapping($day, $day->addDay())->with('user:id,name')])->orderBy('name')->get(),
            'mine' => RoomBooking::where('user_id', $me->id)->where('ends_at', '>', now())->with('room')->orderBy('starts_at')->limit(20)->get(),
            'me' => $me,
        ]);
    }

    /**
     * The booking form, with a room, day and time filled in when given.
     */
    public function book(Request $request): View
    {
        $start = preg_match('/^\d{2}:\d{2}$/', $from = (string) $request->string('from')) ? $from : '';

        return view('rooms.book', [
            'rooms' => Room::with('building')->orderBy('name')->get(),
            'roomId' => ctype_digit($room = (string) $request->string('room')) ? (int) $room : null,
            'date' => $this->day((string) $request->string('date'))->toDateString(),
            'from' => $start,
            'to' => $start === '' ? '' : CarbonImmutable::createFromFormat('H:i', $start)->addHour()->format('H:i'),
        ]);
    }

    public function storeBooking(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'room_id' => ['required', 'integer', Rule::exists(Room::class, 'id')],
            'title' => ['required', 'string', 'max:120'],
            'date' => ['required', 'date_format:Y-m-d'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i', 'after:from'],
            'weeks' => ['nullable', 'integer', 'between:1,'.RoomBooking::MAX_WEEKS],
        ], ['to.after' => 'It has to end after it starts.']);

        $startsAt = CarbonImmutable::parse("{$data['date']} {$data['from']}");
        $endsAt = CarbonImmutable::parse("{$data['date']} {$data['to']}");
        if ($startsAt->isPast()) {
            throw ValidationException::withMessages(['from' => 'That time has already gone.']);
        }
        if ($startsAt->diffInMinutes($endsAt) > RoomBooking::MAX_HOURS * 60) {
            throw ValidationException::withMessages(['to' => 'Book at most '.RoomBooking::MAX_HOURS.' hours at a time.']);
        }
        if ($startsAt->minute % RoomBooking::STEP_MINUTES !== 0 || $endsAt->minute % RoomBooking::STEP_MINUTES !== 0) {
            throw ValidationException::withMessages(['from' => 'Use times on the quarter hour, such as 09:00 or 09:15.']);
        }

        $weeks = (int) ($data['weeks'] ?? 1);
        $seriesId = $weeks > 1 ? (string) Str::uuid() : null;

        [$booked, $skipped] = DB::connection((new RoomBooking)->getConnectionName())->transaction(function () use ($data, $me, $startsAt, $endsAt, $weeks, $seriesId): array {
            $room = Room::whereKey($data['room_id'])->lockForUpdate()->firstOrFail();
            $booked = [];
            $skipped = [];
            for ($week = 0; $week < $weeks; $week++) {
                $from = $startsAt->addWeeks($week);
                $to = $endsAt->addWeeks($week);
                $clash = $room->bookings()->overlapping($from, $to)->with('user:id,name')->first();
                if ($clash !== null) {
                    $skipped[] = "{$from->format('D j M')} (booked by {$clash->user->name})";

                    continue;
                }
                $booked[] = $room->bookings()->create(['user_id' => $me->id, 'title' => $data['title'], 'starts_at' => $from, 'ends_at' => $to, 'series_id' => $seriesId]);
            }

            if ($booked === []) {
                $clash = $room->bookings()->overlapping($startsAt, $endsAt)->with('user:id,name')->first();
                throw ValidationException::withMessages(['from' => $weeks === 1
                    ? "{$room->name} is booked {$clash->timeRange()} by {$clash->user->name}."
                    : "{$room->name} is already booked at that time every one of those weeks."]);
            }

            return [$booked, $skipped];
        });

        $first = $booked[0];
        $more = count($booked) - 1;

        return redirect()->route('rooms.index', ['date' => $first->starts_at->toDateString()])
            ->with('status', "Booked {$first->room->name}, {$first->starts_at->format('D j M')} {$first->timeRange()}"
                .($more > 0 ? " and {$more} more ".str('week')->plural($more) : '').'.'
                .($skipped !== [] ? ' Skipped '.implode(', ', $skipped).'.' : ''));
    }

    /**
     * Cancels one booking, or with ?series=1 this one and the rest of its weekly series still to come.
     */
    public function destroyBooking(Request $request, RoomBooking $booking): RedirectResponse
    {
        abort_unless($booking->canBeCancelledBy(CurrentUser::get()), 403);

        if ($request->boolean('series') && $booking->series_id !== null) {
            $cancelled = RoomBooking::where('series_id', $booking->series_id)->where('starts_at', '>=', $booking->starts_at)->delete();

            return back()->with('status', "Cancelled {$booking->title} in {$booking->room->name}, {$cancelled} ".str('booking')->plural($cancelled).'.');
        }

        $booking->delete();

        return back()->with('status', "Cancelled {$booking->title} in {$booking->room->name}.");
    }

    public function create(): View
    {
        return view('rooms.form', ['room' => new Room, 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $room = Room::create($this->validated($request, null));

        return redirect()->route('rooms.index')->with('status', "Added {$room->name}.");
    }

    public function edit(Room $room): View
    {
        return view('rooms.form', ['room' => $room, 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function update(Request $request, Room $room): RedirectResponse
    {
        $room->update($this->validated($request, $room));

        return redirect()->route('rooms.index')->with('status', 'Saved.');
    }

    /**
     * Removes a room that has no bookings still to come.
     */
    public function destroy(Room $room): RedirectResponse
    {
        if ($room->bookings()->where('ends_at', '>', now())->exists()) {
            return back()->with('status', "{$room->name} has bookings still to come. Cancel them first.");
        }

        $room->delete();

        return redirect()->route('rooms.index')->with('status', "Removed {$room->name}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Room $room): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique(Room::class, 'name')->ignore($room)],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'features' => ['nullable', 'string', 'max:200'],
            'display_hides_titles' => ['boolean'],
        ], ['name.unique' => 'There is already a room with this name.']) + ['building_id' => null, 'capacity' => null, 'features' => null, 'display_hides_titles' => false];
    }

    /**
     * The asked day ("2026-12-07"), or today.
     */
    private function day(string $date): CarbonImmutable
    {
        try {
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : CarbonImmutable::today();
        } catch (Throwable) {
            return CarbonImmutable::today();
        }
    }
}
