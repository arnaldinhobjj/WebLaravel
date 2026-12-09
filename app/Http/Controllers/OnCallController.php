<?php

namespace App\Http\Controllers;

use App\Models\OnCallWeek;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The out-of-hours on-call rota: one person a week, with who is on call now
 * at the top.
 */
class OnCallController extends Controller
{
    /** Weeks shown ahead of this one. */
    public const WEEKS_AHEAD = 8;

    public function index(): View
    {
        $thisWeek = OnCallWeek::mondayOf(today());
        $weeks = collect(range(-2, self::WEEKS_AHEAD))->map(fn (int $offset): Carbon => $thisWeek->copy()->addWeeks($offset));
        $rota = OnCallWeek::with('user')->whereDate('week_starting', '>=', $weeks->first())->whereDate('week_starting', '<=', $weeks->last())->get()
            ->keyBy(fn (OnCallWeek $week): string => $week->week_starting->toDateString());

        return view('on-call.index', [
            'current' => $rota->get($thisWeek->toDateString()),
            'thisWeek' => $thisWeek,
            'weeks' => $weeks,
            'rota' => $rota,
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Put someone on call for a week, or swap who it is. The person is told
     * in the bell unless they set it themselves.
     */
    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'week_starting' => ['required', 'date', 'after_or_equal:'.OnCallWeek::mondayOf(today())->toDateString()],
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['week_starting.after_or_equal' => 'Past weeks can’t be changed.', 'user_id.required' => 'Choose who is on call.']);

        $monday = OnCallWeek::mondayOf(Carbon::parse($data['week_starting']));
        $week = OnCallWeek::whereDate('week_starting', $monday)->first() ?? new OnCallWeek(['week_starting' => $monday]);
        $changedPerson = $week->user_id !== (int) $data['user_id'];
        $week->fill(['user_id' => (int) $data['user_id'], 'phone' => $data['phone'] ?? null, 'note' => $data['note'] ?? null])->save();
        $week->load('user');

        $range = $monday->format('j M').' to '.$monday->copy()->addDays(6)->format('j M');
        if ($changedPerson && $week->user_id !== CurrentUser::get()->id) {
            $week->user->notify(new DueDateReminder("You are on call {$range}", $week->note ?? '', route('on-call.index', [], false)));
        }

        return back()->with('status', "{$week->user->name} is on call {$range}.");
    }
}
