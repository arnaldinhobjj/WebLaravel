<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\Whereabouts;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The in/out board: where everyone is today (or another day this week).
 * Approved leave shows on its own; everyone else says where they are.
 */
class WhereaboutsController extends Controller
{
    public function index(Request $request): View
    {
        $day = $this->dayFrom((string) $request->query('date', '')) ?? CarbonImmutable::today();
        $board = self::board($day);

        return view('whereabouts.index', [
            'day' => $day,
            'days' => collect(range(0, Whereabouts::AHEAD_DAYS))->map(fn (int $offset): CarbonImmutable => CarbonImmutable::today()->addDays($offset)),
            'board' => $board,
            'counts' => $board->countBy('status'),
            'mine' => $board->firstWhere('user.id', CurrentUser::get()->id),
        ]);
    }

    /**
     * Say where you are (or will be) on a day; saving again replaces it.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'on_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(Whereabouts::AHEAD_DAYS)->toDateString()],
            'status' => ['required', Rule::in(array_keys(Whereabouts::STATUSES))],
            'note' => ['nullable', 'string', 'max:120'],
        ], ['on_date.*' => 'Choose today or a day this week.']);

        // whereDate rather than updateOrCreate: SQLite keeps dates with a time part.
        $me = CurrentUser::get();
        $values = ['status' => $data['status'], 'note' => $data['note'] ?? null];
        $entry = Whereabouts::where('user_id', $me->id)->whereDate('on_date', $data['on_date'])->first();
        if ($entry !== null) {
            $entry->update($values);
        } else {
            try {
                Whereabouts::create(['user_id' => $me->id, 'on_date' => $data['on_date']] + $values);
            } catch (UniqueConstraintViolationException) {
                Whereabouts::where('user_id', $me->id)->whereDate('on_date', $data['on_date'])->update($values);
            }
        }

        return redirect()->route('whereabouts.index', ['date' => $data['on_date']])->with('status', 'Saved: '.Whereabouts::STATUSES[$data['status']].'.');
    }

    /**
     * Take your entry off a day, back to "not set".
     */
    public function clear(Request $request): RedirectResponse
    {
        $date = (string) $request->input('on_date');
        Whereabouts::where('user_id', CurrentUser::get()->id)->whereDate('on_date', $date)->delete();

        return redirect()->route('whereabouts.index', ['date' => $date])->with('status', 'Cleared.');
    }

    /**
     * Everyone with where they are on the day: their own entry, else approved
     * leave, else not set. Sorted by status then name.
     *
     * @return Collection<int, array{user: User, status: string, label: string, note: ?string}>
     */
    public static function board(CarbonImmutable $day): Collection
    {
        $entries = Whereabouts::whereDate('on_date', $day)->get()->keyBy('user_id');
        $onLeave = LeaveRequest::approvedBetween($day, $day)->pluck('type', 'user_id');
        $order = ['office' => 0, 'site' => 1, 'home' => 2, 'leave' => 3, 'out' => 4, 'unknown' => 5];

        return User::orderBy('name')->get(['id', 'name'])->map(function (User $user) use ($entries, $onLeave): array {
            $entry = $entries->get($user->id);
            if ($entry !== null) {
                return ['user' => $user, 'status' => $entry->status, 'label' => $entry->statusLabel(), 'note' => $entry->note];
            }
            if ($onLeave->has($user->id)) {
                return ['user' => $user, 'status' => 'leave', 'label' => 'On leave', 'note' => null];
            }

            return ['user' => $user, 'status' => 'unknown', 'label' => 'Not set', 'note' => null];
        })->sortBy(fn (array $row): string => $order[$row['status']].mb_strtolower($row['user']->name))->values();
    }

    private function dayFrom(string $date): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date) ?: null;

        return $day !== null && $day->betweenIncluded(CarbonImmutable::today(), CarbonImmutable::today()->addDays(Whereabouts::AHEAD_DAYS)) ? $day : null;
    }
}
