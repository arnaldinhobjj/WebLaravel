<?php

namespace App\Http\Controllers;

use App\Models\Desk;
use App\Models\DeskBooking;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\Whereabouts;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * How much of the office is used: desks booked against desks available,
 * meeting rooms booked during the working day, and how many people come in
 * on each weekday, over the last few weeks up to yesterday.
 */
class SpaceReportController extends Controller
{
    /** The periods to choose from, in weeks. */
    public const PERIODS = [4, 12, 26];

    /** The working day rooms are measured against. */
    public const DAY_STARTS = 8;

    public const DAY_ENDS = 18;

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];

    public function index(Request $request): View
    {
        $weeks = $this->weeks($request);

        return view('reports.space', ['weeks' => $weeks, ...$this->figures($weeks)]);
    }

    public function export(Request $request): StreamedResponse
    {
        $weeks = $this->weeks($request);
        $figures = $this->figures($weeks);

        return response()->streamDownload(function () use ($figures) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Space', 'Building', 'Kind', 'Capacity', 'Bookings', 'Use %'], escape: '');
            foreach ($figures['desksByBuilding'] as $row) {
                fputcsv($out, array_map(Csv::safe(...), [$row['label'].' desks', $row['label'], 'Desks', $row['desks'], $row['bookings'], $row['percent']]), escape: '');
            }
            foreach ($figures['rooms'] as $row) {
                fputcsv($out, array_map(Csv::safe(...), [$row['room']->name, $row['room']->building?->name, 'Room', $row['room']->capacity, $row['bookings'], $row['percent']]), escape: '');
            }
            fclose($out);
        }, 'space-use-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function weeks(Request $request): int
    {
        $weeks = (int) $request->query('weeks', self::PERIODS[0]);

        return in_array($weeks, self::PERIODS, true) ? $weeks : self::PERIODS[0];
    }

    /**
     * @return array<string, mixed>
     */
    private function figures(int $weeks): array
    {
        $to = CarbonImmutable::yesterday();
        $from = $to->subDays($weeks * 7 - 1);
        $workdays = collect(range(0, $weeks * 7 - 1))->map(fn (int $offset): CarbonImmutable => $from->addDays($offset))->filter(fn (CarbonImmutable $day): bool => $day->isWeekday())->values();
        $perWeekday = $workdays->countBy(fn (CarbonImmutable $day): int => $day->dayOfWeekIso);

        $desks = Desk::with('building')->where('out_of_use', false)->get();
        $deskBookings = DeskBooking::whereDate('booked_on', '>=', $from)->whereDate('booked_on', '<=', $to)->get(['desk_id', 'booked_on'])
            ->filter(fn (DeskBooking $booking): bool => $booking->booked_on->isWeekday() && $desks->contains('id', $booking->desk_id));
        $bookedDays = $deskBookings->countBy(fn (DeskBooking $booking): string => $booking->booked_on->toDateString());
        $peakDay = $bookedDays->sortDesc()->keys()->first();

        $desksByBuilding = $desks->groupBy(fn (Desk $desk): string => (string) $desk->building_id)->map(function (Collection $group) use ($deskBookings, $workdays): array {
            $bookings = $deskBookings->whereIn('desk_id', $group->pluck('id'))->count();

            return ['label' => $group->first()->building?->name ?? 'Not in a building', 'desks' => $group->count(), 'bookings' => $bookings, 'percent' => $this->percent($bookings, $group->count() * $workdays->count())];
        })->sortBy('label')->values();

        $rooms = Room::with('building')->orderBy('name')->get();
        $roomBookings = RoomBooking::where('starts_at', '<', $to->addDay())->where('ends_at', '>', $from)->get(['room_id', 'starts_at', 'ends_at'])->groupBy('room_id');
        $workdaySet = $workdays->mapWithKeys(fn (CarbonImmutable $day): array => [$day->toDateString() => true])->all();
        $roomRows = $rooms->map(function (Room $room) use ($roomBookings, $workdays, $workdaySet): array {
            $bookings = $roomBookings->get($room->id, collect());
            $minutes = $bookings->sum(fn (RoomBooking $booking): int => $this->workingMinutes($booking->starts_at, $booking->ends_at, $workdaySet));

            return ['room' => $room, 'bookings' => $bookings->count(), 'hours' => round($minutes / 60, 1), 'percent' => $this->percent($minutes, $workdays->count() * (self::DAY_ENDS - self::DAY_STARTS) * 60)];
        })->sortByDesc('percent')->values();

        $inOffice = Whereabouts::where('status', 'office')->whereDate('on_date', '>=', $from)->whereDate('on_date', '<=', $to)->get(['on_date'])
            ->countBy(fn (Whereabouts $entry): int => $entry->on_date->dayOfWeekIso);

        return [
            'from' => $from,
            'to' => $to,
            'workdays' => $workdays->count(),
            'deskCount' => $desks->count(),
            'deskPercent' => $this->percent($deskBookings->count(), $desks->count() * $workdays->count()),
            'peak' => $peakDay ? ['day' => CarbonImmutable::parse($peakDay), 'booked' => $bookedDays[$peakDay]] : null,
            'neverBooked' => $desks->whereNotIn('id', $deskBookings->pluck('desk_id')->unique())->sortBy('code')->values(),
            'desksByBuilding' => $desksByBuilding,
            'byWeekday' => collect(self::WEEKDAYS)->map(fn (string $label, int $iso): array => [
                'label' => $label,
                'desks' => $perWeekday->get($iso) ? round($deskBookings->filter(fn (DeskBooking $booking): bool => $booking->booked_on->dayOfWeekIso === $iso)->count() / $perWeekday[$iso], 1) : 0,
                'people' => $perWeekday->get($iso) ? round(($inOffice[$iso] ?? 0) / $perWeekday[$iso], 1) : 0,
            ]),
            'rooms' => $roomRows,
            'deskHeat' => $desks->sortBy('code')->values()->map(fn (Desk $desk): array => [
                'desk' => $desk,
                'cells' => collect(self::WEEKDAYS)->map(fn (string $label, int $iso): int => $this->percent(
                    $deskBookings->filter(fn (DeskBooking $booking): bool => $booking->desk_id === $desk->id && $booking->booked_on->dayOfWeekIso === $iso)->count(),
                    $perWeekday->get($iso, 0),
                ))->all(),
            ]),
            'roomHeat' => $this->roomHeat($roomBookings->flatten(1), $workdaySet, $perWeekday, $rooms->count()),
            'roomPercent' => $this->percent((int) $roomRows->sum(fn (array $row): float => $row['hours'] * 60), $rooms->count() * $workdays->count() * (self::DAY_ENDS - self::DAY_STARTS) * 60),
        ];
    }

    /**
     * How busy the rooms are, weekday by hour: the share of room-hours booked.
     *
     * @param  Collection<int, RoomBooking>  $bookings
     * @param  array<string, true>  $workdays  dates as Y-m-d
     * @param  Collection<int, int>  $perWeekday  how many of each weekday the period has
     * @return array<int, array<int, int>> weekday (1 = Monday) => hour => percent
     */
    private function roomHeat(Collection $bookings, array $workdays, Collection $perWeekday, int $roomCount): array
    {
        $hours = range(self::DAY_STARTS, self::DAY_ENDS - 1);
        $minutes = array_fill_keys(array_keys(self::WEEKDAYS), array_fill_keys($hours, 0));

        foreach ($bookings as $booking) {
            for ($day = CarbonImmutable::parse($booking->starts_at)->startOfDay(); $day->lt($booking->ends_at); $day = $day->addDay()) {
                if (! isset($workdays[$day->toDateString()])) {
                    continue;
                }
                foreach ($hours as $hour) {
                    $start = $booking->starts_at->greaterThan($day->setTime($hour, 0)) ? $booking->starts_at : $day->setTime($hour, 0);
                    $end = $booking->ends_at->lessThan($day->setTime($hour + 1, 0)) ? $booking->ends_at : $day->setTime($hour + 1, 0);
                    if ($end->greaterThan($start)) {
                        $minutes[$day->dayOfWeekIso][$hour] += (int) $start->diffInMinutes($end);
                    }
                }
            }
        }

        return collect($minutes)->map(fn (array $byHour, int $iso): array => collect($byHour)
            ->map(fn (int $used): int => $this->percent($used, $roomCount * $perWeekday->get($iso, 0) * 60))->all())->all();
    }

    /**
     * Minutes of a booking inside the working day, counting only the days it
     * covers that are working days of the period.
     *
     * @param  array<string, true>  $workdays  dates as Y-m-d
     */
    private function workingMinutes(CarbonInterface $startsAt, CarbonInterface $endsAt, array $workdays): int
    {
        $minutes = 0;
        for ($day = CarbonImmutable::parse($startsAt)->startOfDay(); $day->lt($endsAt); $day = $day->addDay()) {
            if (! isset($workdays[$day->toDateString()])) {
                continue;
            }
            $open = $day->setTime(self::DAY_STARTS, 0);
            $close = $day->setTime(self::DAY_ENDS, 0);
            $start = $startsAt->greaterThan($open) ? $startsAt : $open;
            $end = $endsAt->lessThan($close) ? $endsAt : $close;
            if ($end->greaterThan($start)) {
                $minutes += (int) $start->diffInMinutes($end);
            }
        }

        return $minutes;
    }

    private function percent(int|float $used, int|float $available): int
    {
        return $available > 0 ? (int) round($used / $available * 100) : 0;
    }
}
