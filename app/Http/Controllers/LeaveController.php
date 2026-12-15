<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Notifications\DueDateReminder;
use App\Support\Csv;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Leave: everyone asks for days off and sees who is away; people who
 * approve leave decide on everyone else's requests.
 */
class LeaveController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $approves = $me->can('leave.approve');
        $tabs = $approves ? LeaveRequest::TABS : array_diff_key(LeaveRequest::TABS, ['approve' => true, 'all' => true]);
        $tab = array_key_exists($chosen = (string) $request->string('tab'), $tabs) ? $chosen : ($approves && LeaveRequest::awaiting($me)->exists() ? 'approve' : 'mine');

        $inTab = fn (string $key): Builder => match ($key) {
            'approve' => LeaveRequest::awaiting($me)->orderBy('starts_on'),
            'away' => LeaveRequest::approvedBetween(today(), today()->addYear())->orderBy('starts_on'),
            'all' => LeaveRequest::query()->latest('starts_on'),
            default => LeaveRequest::where('user_id', $me->id)->latest('starts_on'),
        };

        $requests = $inTab($tab)->with(['user', 'decider'])->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        return view('leave.index', [
            'requests' => $requests,
            'clashes' => $tab === 'approve' ? $requests->getCollection()->mapWithKeys(fn (LeaveRequest $leave): array => [$leave->id => $leave->clashingShifts()]) : collect(),
            'counts' => collect($tabs)->map(fn (string $label, string $key): int => $inTab($key)->count()),
            'tabs' => $tabs,
            'tab' => $tab,
            'me' => $me,
            'approves' => $approves,
            'annualTaken' => LeaveRequest::annualDaysTaken($me, today()->year),
        ]);
    }

    /**
     * Annual leave taken, waiting and left, and sick days, for everyone in a year.
     */
    public function balances(Request $request): View
    {
        $year = $this->balanceYear($request);

        return view('leave.balances', ['year' => $year, 'balances' => LeaveRequest::balances($year)]);
    }

    public function exportBalances(Request $request): StreamedResponse
    {
        $year = $this->balanceYear($request);
        $balances = LeaveRequest::balances($year);

        return response()->streamDownload(function () use ($balances) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Allowance', 'Annual taken', 'Annual waiting', 'Annual left', 'Sick days'], escape: '');
            foreach ($balances as $row) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $row['user']->name, $row['user']->email, LeaveRequest::ANNUAL_ALLOWANCE, $row['taken'], $row['waiting'], $row['left'], $row['sick'],
                ]), escape: '');
            }
            fclose($out);
        }, "leave-balances-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The year asked for, within a few years of now; this year otherwise.
     */
    private function balanceYear(Request $request): int
    {
        $year = $request->integer('year', today()->year);

        return $year >= today()->year - 5 && $year <= today()->year + 1 ? $year : today()->year;
    }

    public function create(): View
    {
        $me = CurrentUser::get();

        return view('leave.form', ['annualTaken' => LeaveRequest::annualDaysTaken($me, today()->year)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
            'starts_on' => ['required', 'date', Rule::when($request->input('type') !== 'sick', 'after_or_equal:today')],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:200'],
        ], [
            'starts_on.after_or_equal' => 'Leave can’t start in the past. Sick days can.',
            'ends_on.after_or_equal' => 'The last day can’t be before the first.',
        ]);

        [$from, $to] = [CarbonImmutable::parse($data['starts_on']), CarbonImmutable::parse($data['ends_on'])];
        if ($from->diffInDays($to) >= LeaveRequest::MAX_SPAN_DAYS) {
            throw ValidationException::withMessages(['ends_on' => 'Ask for at most '.LeaveRequest::MAX_SPAN_DAYS.' days at a time.']);
        }
        if (($days = LeaveRequest::workingDays($from, $to)) === 0) {
            throw ValidationException::withMessages(['starts_on' => 'Those days are a weekend.']);
        }

        $leave = DB::connection((new LeaveRequest)->getConnectionName())->transaction(function () use ($me, $data, $from, $to, $days): LeaveRequest {
            $me->newQuery()->whereKey($me->id)->lockForUpdate()->first();
            $overlap = LeaveRequest::where('user_id', $me->id)->whereIn('status', ['pending', 'approved'])
                ->where('starts_on', '<', $to->copy()->addDay()->toDateString())->where('ends_on', '>=', $from->toDateString())->first();
            if ($overlap !== null) {
                throw ValidationException::withMessages(['starts_on' => "You already asked for {$overlap->period()}."]);
            }
            if ($data['type'] === 'annual') {
                foreach (range($from->year, $to->year) as $year) {
                    $total = LeaveRequest::annualDaysTaken($me, $year) + LeaveRequest::workingDaysInYear($from, $to, $year);
                    if ($total > LeaveRequest::ANNUAL_ALLOWANCE) {
                        throw ValidationException::withMessages(['ends_on' => "That makes {$total} of your ".LeaveRequest::ANNUAL_ALLOWANCE." days for {$year}."]);
                    }
                }
            }

            return LeaveRequest::create($data + ['user_id' => $me->id, 'days' => $days, 'status' => 'pending']);
        });

        $shifts = $leave->clashingShifts()->count();

        return redirect()->route('leave.index')->with('status', "Asked for {$days} ".str('day')->plural($days).' off.'
            .($shifts > 0 ? " You have {$shifts} ".str('shift')->plural($shifts).' then; whoever approves it will see '.($shifts === 1 ? 'it' : 'them').'.' : ''));
    }

    /**
     * Approves or declines someone else's request.
     */
    public function decide(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($leave->canBeDecidedBy($me), 403);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'decision_note' => ['nullable', 'required_if:decision,decline', 'string', 'max:200'],
        ], ['decision_note.required_if' => 'Say why, so they can ask for other days.']);

        // Only while it still waits: the person may have just cancelled it,
        // or another approver decided it.
        $changes = [
            'status' => $data['decision'] === 'approve' ? 'approved' : 'declined',
            'decided_by_id' => $me->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ];
        $updated = LeaveRequest::whereKey($leave->id)->where('status', 'pending')->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This request has just been cancelled or decided; reload the page.');
        $leave->forceFill($changes)->syncOriginal();
        $leave->user->notify(new DueDateReminder(
            ($leave->status === 'approved' ? 'Your leave was approved: ' : 'Your leave was declined: ').$leave->period(),
            collect([$me->name, $leave->decision_note])->filter()->implode(' · '),
            route('leave.index', [], false),
        ));

        return back()->with('status', ($data['decision'] === 'approve' ? 'Approved' : 'Declined')." {$leave->user->name}’s leave for {$leave->period()}.");
    }

    public function cancel(LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->canBeCancelledBy(CurrentUser::get()), 403);
        $updated = LeaveRequest::whereKey($leave->id)
            ->where(fn (Builder $query) => $query->where('status', 'pending')->orWhere(fn (Builder $approved) => $approved->where('status', 'approved')->whereDate('starts_on', '>', today())))
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This request has just been decided; reload the page.');
        $leave->forceFill(['status' => 'cancelled'])->syncOriginal();

        return back()->with('status', "Cancelled your leave for {$leave->period()}.");
    }
}
