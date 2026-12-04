<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\User;
use App\Support\CurrentUser;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * The staff rota, a week at a time: who works when and where, who is on
 * shift now, and planning the week (add shifts, copy last week).
 */
class ShiftController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $weekStart = $this->weekStart($request->string('week'));
        $weekEnd = $weekStart->copy()->addWeek();
        $mine = $request->boolean('mine');

        $shifts = Shift::with('user')
            ->where('starts_at', '>=', $weekStart)->where('starts_at', '<', $weekEnd)
            ->when($mine, fn ($query) => $query->where('user_id', $me->id))
            ->orderBy('starts_at')
            ->get();

        $rows = $shifts->groupBy('user_id')
            ->map(fn (Collection $theirs): array => [
                'person' => $theirs->first()->user,
                'days' => $theirs->groupBy(fn (Shift $shift): string => $shift->starts_at->toDateString()),
                'hours' => round($theirs->sum(fn (Shift $shift): float => $shift->hours()), 1),
            ])
            ->sortBy(fn (array $row): string => mb_strtolower($row['person']->name))
            ->values();

        return view('shifts.index', [
            'me' => $me,
            'weekStart' => $weekStart,
            'days' => collect(range(0, 6))->map(fn (int $offset): Carbon => $weekStart->copy()->addDays($offset)),
            'rows' => $rows,
            'mine' => $mine,
            'onShiftNow' => Shift::with('user')->happeningNow()->orderBy('ends_at')->get(),
            'people' => User::orderBy('name')->get(['id', 'name']),
            'positions' => Shift::whereNotNull('position')->distinct()->orderBy('position')->limit(50)->pluck('position'),
            'lastWeekCount' => Shift::where('starts_at', '>=', $weekStart->copy()->subWeek())->where('starts_at', '<', $weekStart)->count(),
        ]);
    }

    /**
     * Adds the same shift on each ticked day of the week.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'dates' => ['required', 'array', 'min:1', 'max:7'],
            'dates.*' => ['date_format:Y-m-d', 'distinct'],
        ] + $this->timeRules(), ['dates.required' => 'Tick at least one day.']);

        $planned = collect($data['dates'])->map(fn (string $date): array => Shift::timesFor($date, $data['start'], $data['end']));
        foreach ($planned as [$startsAt, $endsAt]) {
            $this->assertFree((int) $data['user_id'], $startsAt, $endsAt, null, 'dates');
        }

        $me = CurrentUser::get();
        foreach ($planned as [$startsAt, $endsAt]) {
            Shift::create([
                'user_id' => $data['user_id'], 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'position' => $data['position'] ?? null, 'note' => $data['note'] ?? null, 'created_by_id' => $me->id,
            ]);
        }

        $count = $planned->count();

        return redirect()->route('shifts.index', ['week' => $this->weekStart($data['dates'][0])->toDateString()])
            ->with('status', "Added {$count} ".str('shift')->plural($count).' for '.User::find($data['user_id'])->name.'.');
    }

    public function edit(Shift $shift): View
    {
        return view('shifts.edit', [
            'shift' => $shift,
            'people' => User::orderBy('name')->get(['id', 'name']),
            'positions' => Shift::whereNotNull('position')->distinct()->orderBy('position')->limit(50)->pluck('position'),
        ]);
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'date' => ['required', 'date_format:Y-m-d'],
        ] + $this->timeRules());

        [$startsAt, $endsAt] = Shift::timesFor($data['date'], $data['start'], $data['end']);
        $this->assertFree((int) $data['user_id'], $startsAt, $endsAt, $shift, 'date');

        $shift->update([
            'user_id' => $data['user_id'], 'starts_at' => $startsAt, 'ends_at' => $endsAt,
            'position' => $data['position'] ?? null, 'note' => $data['note'] ?? null,
        ]);

        return redirect()->route('shifts.index', ['week' => $this->weekStart($data['date'])->toDateString()])->with('status', 'Shift saved.');
    }

    public function destroy(Shift $shift): RedirectResponse
    {
        $week = $this->weekStart($shift->starts_at->toDateString())->toDateString();
        $shift->delete();

        return redirect()->route('shifts.index', ['week' => $week])->with('status', 'Shift removed.');
    }

    /**
     * Copies the previous week's shifts into this week, one week later,
     * skipping any that would overlap a shift the person already has.
     */
    public function copyPreviousWeek(Request $request): RedirectResponse
    {
        $weekStart = $this->weekStart($request->string('week'));
        $me = CurrentUser::get();
        $copied = 0;
        $skipped = 0;

        $previous = Shift::where('starts_at', '>=', $weekStart->copy()->subWeek())->where('starts_at', '<', $weekStart)->orderBy('starts_at')->get();
        foreach ($previous as $shift) {
            $startsAt = $shift->starts_at->copy()->addWeek();
            $endsAt = $shift->ends_at->copy()->addWeek();

            if (Shift::where('user_id', $shift->user_id)->overlapping($startsAt, $endsAt)->exists()) {
                $skipped++;

                continue;
            }

            Shift::create([
                'user_id' => $shift->user_id, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'position' => $shift->position, 'note' => $shift->note, 'created_by_id' => $me->id,
            ]);
            $copied++;
        }

        $message = "Copied {$copied} ".str('shift')->plural($copied).' from last week.'
            .($skipped > 0 ? " Skipped {$skipped} that would overlap a shift already planned." : '');

        return redirect()->route('shifts.index', ['week' => $weekStart->toDateString()])->with('status', $message);
    }

    /**
     * The Monday of the week holding $date (this week when it's missing or invalid).
     */
    private function weekStart(mixed $date): Carbon
    {
        $date = (string) $date;

        try {
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? Carbon::createFromFormat('!Y-m-d', $date) : today();
        } catch (Throwable) {
            $day = today();
        }

        return ($day ?: today())->startOfWeek(Carbon::MONDAY);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function timeRules(): array
    {
        return [
            'start' => ['required', 'date_format:H:i'],
            'end' => ['required', 'date_format:H:i', function (string $attribute, mixed $value, Closure $fail): void {
                $start = request()->string('start');
                if (preg_match('/^\d{2}:\d{2}$/', (string) $start) && preg_match('/^\d{2}:\d{2}$/', (string) $value)) {
                    [$startsAt, $endsAt] = Shift::timesFor('2000-01-03', (string) $start, (string) $value);
                    if ($startsAt->diffInMinutes($endsAt) > Shift::MAX_HOURS * 60) {
                        $fail('A shift can be at most '.Shift::MAX_HOURS.' hours.');
                    }
                }
            }],
            'position' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * Refuses a shift that overlaps one the person already has.
     */
    private function assertFree(int $userId, Carbon $startsAt, Carbon $endsAt, ?Shift $except, string $errorKey): void
    {
        $clash = Shift::where('user_id', $userId)
            ->overlapping($startsAt, $endsAt)
            ->when($except, fn ($query) => $query->whereKeyNot($except->id))
            ->first();

        if ($clash !== null) {
            throw ValidationException::withMessages([
                $errorKey => User::find($userId)->name.' already has a shift then ('.$clash->starts_at->format('D j M').', '.$clash->timeRange().').',
            ]);
        }
    }
}
