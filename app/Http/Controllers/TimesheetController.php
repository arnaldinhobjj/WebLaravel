<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\Timesheet;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Weekly timesheets: each person puts down their hours for Monday to
 * Sunday and sends them to their manager, who approves or sends them back.
 */
class TimesheetController extends Controller
{
    public const TABS = ['mine' => 'My timesheet', 'approve' => 'To approve'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $mayApprove = $me->can('timesheets.approve') || $me->reports()->exists();
        $tab = $request->query('tab') === 'approve' && $mayApprove ? 'approve' : 'mine';
        $weekStart = self::weekStart($request->query('week'));

        if ($tab === 'approve') {
            return view('timesheets.index', [
                'tab' => $tab,
                'mayApprove' => true,
                'weekStart' => $weekStart,
                'waiting' => Timesheet::with(['user', 'entries'])->where('status', 'submitted')
                    ->when(! $me->can('timesheets.approve'), fn (Builder $query) => $query->whereHas('user', fn (Builder $person) => $person->where('manager_id', $me->id)))
                    ->orderBy('week_starts_on')->orderBy('submitted_at')->get(),
            ]);
        }

        $timesheet = Timesheet::with(['entries', 'decidedBy'])->where('user_id', $me->id)->whereDate('week_starts_on', $weekStart->toDateString())->first();
        $rostered = Shift::where('user_id', $me->id)
            ->where('starts_at', '>=', $weekStart)->where('starts_at', '<', $weekStart->addWeek())->get()
            ->groupBy(fn (Shift $shift): string => $shift->starts_at->toDateString())
            ->map(fn ($shifts): float => round($shifts->sum(fn (Shift $shift): float => $shift->hours()), 2));

        return view('timesheets.index', [
            'tab' => $tab,
            'mayApprove' => $mayApprove,
            'weekStart' => $weekStart,
            'timesheet' => $timesheet,
            'entries' => $timesheet?->entries->keyBy(fn ($entry): string => $entry->worked_on->toDateString()) ?? collect(),
            'rostered' => $rostered,
        ]);
    }

    /**
     * Saves the week as a draft, or sends it for approval.
     */
    public function save(Request $request, string $week): RedirectResponse
    {
        $me = CurrentUser::get();
        $weekStart = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $week), null, false);
        abort_unless($weekStart instanceof CarbonImmutable && $weekStart->isMonday() && $weekStart->toDateString() === $week, 404);

        $timesheet = Timesheet::with('entries')->where('user_id', $me->id)->whereDate('week_starts_on', $week)->first();
        if ($timesheet !== null && ! $timesheet->isEditable()) {
            throw ValidationException::withMessages(['hours' => 'This timesheet has been sent and can’t be changed now.'])->errorBag('timesheet');
        }

        $days = collect(range(0, 6))->map(fn (int $offset): string => $weekStart->addDays($offset)->toDateString());
        $data = $request->validateWithBag('timesheet', [
            'action' => ['required', Rule::in(['save', 'submit'])],
            'hours' => ['array'],
            'hours.*' => ['nullable', 'numeric', 'min:0', 'max:'.Timesheet::MAX_DAY_HOURS, 'decimal:0,2'],
            'notes' => ['array'],
            'notes.*' => ['nullable', 'string', 'max:200'],
        ], [
            'hours.*.max' => 'Nobody works more than '.Timesheet::MAX_DAY_HOURS.' hours in a day.',
            'hours.*.numeric' => 'Hours have to be a number, e.g. 7.5.',
        ]);

        $rows = $days->mapWithKeys(fn (string $day): array => [$day => [
            'hours' => round((float) ($data['hours'][$day] ?? 0), 2),
            'note' => trim((string) ($data['notes'][$day] ?? '')),
        ]])->filter(fn (array $row): bool => $row['hours'] > 0 || $row['note'] !== '');

        $submitting = $data['action'] === 'submit';
        if ($submitting && $rows->sum('hours') <= 0) {
            throw ValidationException::withMessages(['hours' => 'Put down the hours you worked before sending it.'])->errorBag('timesheet');
        }
        if ($submitting && $weekStart->isAfter(today())) {
            throw ValidationException::withMessages(['hours' => 'You can send it once the week has started.'])->errorBag('timesheet');
        }

        DB::connection(config('fortvale.connections.people'))->transaction(function () use ($me, $weekStart, $timesheet, $rows, $submitting): void {
            // Recheck under a lock: another tab may have sent it, or its
            // manager decided it, since it was loaded above.
            $timesheet = $timesheet === null
                ? Timesheet::create(['user_id' => $me->id, 'week_starts_on' => $weekStart, 'status' => 'draft'])
                : Timesheet::whereKey($timesheet->id)->lockForUpdate()->firstOrFail();
            if (! $timesheet->isEditable()) {
                throw ValidationException::withMessages(['hours' => 'This timesheet has been sent and can’t be changed now.'])->errorBag('timesheet');
            }
            $timesheet->entries()->delete();
            foreach ($rows as $day => $row) {
                $timesheet->entries()->create(['worked_on' => $day, 'hours' => $row['hours'], 'note' => $row['note'] === '' ? null : $row['note']]);
            }
            if ($submitting) {
                $timesheet->update(['status' => 'submitted', 'submitted_at' => now(), 'decided_by_id' => null, 'decided_at' => null, 'decision_note' => null]);
            }
        });

        return redirect()->route('timesheets.index', ['week' => $week])->with('status', $submitting
            ? ($me->manager ? "Sent to {$me->manager->name} to approve." : 'Sent for approval.')
            : 'Saved. Send it when the week is done.');
    }

    public function show(Timesheet $timesheet): View
    {
        $me = CurrentUser::get();
        abort_unless($timesheet->isVisibleTo($me), 404);

        return view('timesheets.show', [
            'timesheet' => $timesheet->load(['user', 'entries', 'decidedBy']),
            'mayDecide' => $timesheet->mayBeDecidedBy($me),
        ]);
    }

    public function decide(Request $request, Timesheet $timesheet): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($timesheet->isVisibleTo($me), 404);
        abort_unless($timesheet->mayBeDecidedBy($me), 403);

        $data = $request->validateWithBag('decision', [
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_note' => ['nullable', 'string', 'max:500', 'required_if:decision,rejected'],
        ], ['decision_note.required_if' => 'Say what needs changing.']);

        DB::connection(config('fortvale.connections.people'))->transaction(function () use ($request, $timesheet, $data, $me): void {
            // Another approver may have decided it since it was loaded, and
            // it may have been sent back, changed and sent again: the form
            // carries when the hours it showed were sent.
            $locked = Timesheet::whereKey($timesheet->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'submitted', 409, 'This timesheet has already been decided.');
            abort_unless($locked->submitted_at?->format('Y-m-d H:i:s') === $request->input('submitted_at'), 409, 'This timesheet has been sent again since you opened it; reload the page to see the hours.');
            $timesheet->update(['status' => $data['decision'], 'decision_note' => $data['decision_note'] ?? null, 'decided_by_id' => $me->id, 'decided_at' => now()]);
        });
        $week = $timesheet->week_starts_on->format('j M');
        $timesheet->user?->notify(new DueDateReminder(
            $data['decision'] === 'approved' ? "Timesheet approved: week of {$week}" : "Timesheet sent back: week of {$week}",
            $data['decision'] === 'approved' ? "Approved by {$me->name}." : $data['decision_note'],
            route('timesheets.show', $timesheet, false),
        ));

        return redirect()->route('timesheets.index', ['tab' => 'approve'])->with('status', $data['decision'] === 'approved'
            ? "Approved {$timesheet->user->name}’s timesheet."
            : "Sent {$timesheet->user->name}’s timesheet back.");
    }

    /**
     * The Monday of the week holding the given date, or of this week.
     */
    public static function weekStart(mixed $date): CarbonImmutable
    {
        $parsed = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $date), null, false) : null;

        return ($parsed ?: CarbonImmutable::today())->startOfWeek(CarbonImmutable::MONDAY);
    }
}
