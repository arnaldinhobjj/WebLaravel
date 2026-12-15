<?php

namespace App\Http\Controllers;

use App\Models\OvertimeClaim;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Services\Approvals;
use App\Support\Csv;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Overtime: people claim extra hours, someone else approves them in the
 * Approvals inbox, and approvers see monthly totals per person.
 */
class OvertimeController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();

        return view('overtime.index', [
            'claims' => OvertimeClaim::where('user_id', $me->id)->with('decidedBy')->latest('worked_on')->latest('id')->paginate(30),
            'waiting' => $me->hasPermission('overtime.approve') ? Approvals::overtime($me)?->count() : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'worked_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(OvertimeClaim::CLAIM_WITHIN_DAYS)->toDateString()],
            'hours' => ['required', 'numeric', 'min:0.25', 'max:'.OvertimeClaim::MAX_HOURS_PER_DAY, 'multiple_of:0.25'],
            'rate' => ['required', Rule::in(array_keys(OvertimeClaim::RATES))],
            'reason' => ['required', 'string', 'max:200'],
        ], [
            'worked_on.before_or_equal' => 'Claim overtime once you have worked it.',
            'worked_on.after_or_equal' => 'Overtime has to be claimed within '.OvertimeClaim::CLAIM_WITHIN_DAYS.' days.',
            'hours.multiple_of' => 'Claim in quarter hours, such as 1.25 or 2.5.',
            'reason.required' => 'Say what the overtime was for.',
        ]);

        $workedOn = CarbonImmutable::parse($data['worked_on']);
        $already = (float) OvertimeClaim::where('user_id', $me->id)->whereIn('status', ['pending', 'approved'])
            ->where('worked_on', '>=', $workedOn->toDateString())->where('worked_on', '<', $workedOn->addDay()->toDateString())->sum('hours');
        if ($already + (float) $data['hours'] > OvertimeClaim::MAX_HOURS_PER_DAY) {
            throw ValidationException::withMessages(['hours' => 'You have already claimed '.OvertimeClaim::formatHours($already).' hours for that day; no more than '.OvertimeClaim::MAX_HOURS_PER_DAY.' in a day.']);
        }

        $claim = OvertimeClaim::create($data + ['user_id' => $me->id, 'status' => 'pending']);

        return redirect()->route('overtime.index')->with('status', 'Claimed '.OvertimeClaim::formatHours($claim->hours)." hours for {$claim->worked_on->format('D j M')}. It now waits for approval.");
    }

    public function cancel(OvertimeClaim $claim): RedirectResponse
    {
        abort_unless($claim->canBeCancelledBy(CurrentUser::get()), 403);
        $updated = OvertimeClaim::whereKey($claim->id)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This claim has just been decided; reload the page.');

        return back()->with('status', "Cancelled your claim for {$claim->worked_on->format('j M')}.");
    }

    public function decide(Request $request, OvertimeClaim $claim): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($claim->canBeDecidedBy($me), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_note' => ['nullable', 'required_if:decision,reject', 'string', 'max:200'],
        ], ['decision_note.required_if' => 'Say why it was rejected.']);

        // Only while it still waits: the person may have just cancelled it,
        // or another approver decided it.
        $changes = [
            'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
            'decided_by_id' => $me->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null,
        ];
        $updated = OvertimeClaim::whereKey($claim->id)->where('status', 'pending')->update([...$changes, 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'This claim has just been cancelled or decided; reload the page.');
        $claim->forceFill($changes)->syncOriginal();
        $hours = OvertimeClaim::formatHours($claim->hours);
        $claim->user->notify(new DueDateReminder(
            ($claim->status === 'approved' ? 'Overtime approved: ' : 'Overtime rejected: ')."{$hours} hours on {$claim->worked_on->format('j M')}",
            collect([$me->name, $claim->decision_note])->filter()->implode(' · '),
            route('overtime.index', [], false),
        ));

        return back()->with('status', ($claim->status === 'approved' ? 'Approved' : 'Rejected')." {$claim->user->name}’s {$hours} hours on {$claim->worked_on->format('j M')}.");
    }

    /**
     * Approved hours per person for a month.
     */
    public function totals(Request $request): View
    {
        $month = $this->month($request);

        return view('overtime.totals', ['month' => $month, 'rows' => $this->monthlyRows($month)]);
    }

    public function exportTotals(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $rows = $this->monthlyRows($month);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Claims', 'Plain time hours', 'Time and a half hours', 'Double time hours', 'Total hours', 'Hours to pay at plain rate'], escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $row['user']->name, $row['user']->email, $row['claims'],
                    $row['byRate']['1.0'], $row['byRate']['1.5'], $row['byRate']['2.0'], $row['hours'], $row['paid'],
                ]), escape: '');
            }
            fclose($out);
        }, 'overtime-'.$month->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Collection<int, array{user: User, claims: int, byRate: array<string, float>, hours: float, paid: float}>
     */
    private function monthlyRows(CarbonImmutable $month): Collection
    {
        return OvertimeClaim::where('status', 'approved')
            ->where('worked_on', '>=', $month->toDateString())->where('worked_on', '<', $month->addMonth()->toDateString())
            ->with('user:id,name,email')->get()
            ->groupBy('user_id')
            ->map(function (Collection $claims): array {
                $byRate = collect(OvertimeClaim::RATES)->map(fn (string $label, string $rate): float => round($claims->filter(fn (OvertimeClaim $claim): bool => number_format($claim->rate, 1, '.', '') === $rate)->sum('hours'), 2))->all();

                return [
                    'user' => $claims->first()->user, 'claims' => $claims->count(), 'byRate' => $byRate,
                    'hours' => round($claims->sum('hours'), 2), 'paid' => round($claims->sum(fn (OvertimeClaim $claim): float => $claim->hours * $claim->rate), 2),
                ];
            })
            ->sortBy(fn (array $row): string => $row['user']->name)->values();
    }

    /**
     * The first of the month asked for (?month=2026-11), this month otherwise.
     */
    private function month(Request $request): CarbonImmutable
    {
        $asked = (string) $request->query('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $asked) ? CarbonImmutable::createFromFormat('!Y-m', $asked) : today()->toImmutable();

        return $month->startOfMonth()->gt(today()) ? today()->toImmutable()->startOfMonth() : $month->startOfMonth();
    }
}
