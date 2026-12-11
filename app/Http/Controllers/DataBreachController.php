<?php

namespace App\Http\Controllers;

use App\Models\DataBreach;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Data breaches: anyone reports one, and whoever handles them assesses
 * the risk, contains it, reports it to the regulator within 72 hours when
 * it risks people's rights, tells those affected when the risk is high,
 * and closes it with what was learnt.
 */
class DataBreachController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $manages = $me->hasPermission('breaches.manage');
        $tabs = $manages ? DataBreach::TABS : ['mine' => 'Reported by me'];
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : array_key_first($tabs);
        $open = DataBreach::visibleTo($me)->where('status', 'open')->get();

        return view('data-breaches.index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'manages' => $manages,
            'breaches' => DataBreach::with('reportedBy')->visibleTo($me)
                ->when($tab === 'open', fn ($query) => $query->where('status', 'open'))
                ->when($tab === 'closed', fn ($query) => $query->where('status', 'closed'))
                ->when($tab === 'mine', fn ($query) => $query->where('reported_by_id', $me->id))
                ->orderByDesc('discovered_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'openCount' => $open->count(),
            'toReport' => $open->filter(fn (DataBreach $breach): bool => $breach->reported_at === null && $breach->mayNeedReporting())->count(),
            'lateCount' => $open->filter(fn (DataBreach $breach): bool => $breach->isReportOverdue())->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'discovered_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.today()->subYear()->toDateString()],
            'description' => ['required', 'string', 'max:2000'],
            'data_affected' => ['nullable', 'string', 'max:1000'],
            'people_affected' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ], [
            'title.required' => 'Give it a short title, e.g. “Payroll file emailed to the wrong person”.',
            'discovered_at.before_or_equal' => 'That time hasn’t come yet.',
            'description.required' => 'Say what happened.',
        ]);

        $me = CurrentUser::get();
        $breach = DataBreach::create([...$data, 'discovered_at' => Carbon::parse($data['discovered_at']), 'status' => 'open', 'reported_by_id' => $me->id]);

        Notification::send(
            User::whoCan('breaches.manage')->reject(fn (User $user): bool => $user->id === $me->id),
            new DueDateReminder(
                "Possible data breach: {$breach->title}",
                "Reported by {$me->name}. If it risks people’s rights it must be reported to the regulator by ".$breach->reportBy()->format('D j M, H:i').'.',
                route('data-breaches.show', $breach),
            ),
        );

        return redirect()->route('data-breaches.show', $breach)->with('status', "Thanks. {$breach->reference()} has gone to the people who handle breaches.");
    }

    public function show(DataBreach $dataBreach): View
    {
        abort_unless($dataBreach->isVisibleTo(CurrentUser::get()), 404);

        return view('data-breaches.show', ['breach' => $dataBreach->load(['reportedBy', 'handledBy'])]);
    }

    public function assess(Request $request, DataBreach $dataBreach): RedirectResponse
    {
        $data = $request->validateWithBag('assess', [
            'risk' => ['required', Rule::in(array_keys(DataBreach::RISKS))],
            'risk_reason' => ['nullable', 'string', 'max:500', 'required_if:risk,unlikely'],
            'people_affected' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'data_affected' => ['nullable', 'string', 'max:1000'],
        ], ['risk_reason.required_if' => 'Say why it isn’t being reported: the regulator can ask.']);

        $this->updateWhileOpen($dataBreach, [
            'risk' => $data['risk'],
            'risk_reason' => filled($data['risk_reason'] ?? null) ? trim($data['risk_reason']) : null,
            'people_affected' => $data['people_affected'] ?? $dataBreach->people_affected,
            'data_affected' => filled($data['data_affected'] ?? null) ? trim($data['data_affected']) : $dataBreach->data_affected,
            'handled_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('data-breaches.show', $dataBreach)->with('status', match ($data['risk']) {
            'unlikely' => 'Assessed. It doesn’t need reporting.',
            'risk' => 'Assessed. Report it to the regulator by '.$dataBreach->reportBy()->format('D j M, H:i').'.',
            'high' => 'Assessed. Report it to the regulator by '.$dataBreach->reportBy()->format('D j M, H:i').' and tell the people affected.',
        });
    }

    public function contain(Request $request, DataBreach $dataBreach): RedirectResponse
    {
        $data = $request->validateWithBag('contain', [
            'contained_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$dataBreach->discovered_at->toDateString()],
        ], ['contained_at.before_or_equal' => 'That time hasn’t come yet.']);

        $this->updateWhileOpen($dataBreach, ['contained_at' => Carbon::parse($data['contained_at'])]);

        return redirect()->route('data-breaches.show', $dataBreach)->with('status', 'Marked as contained.');
    }

    public function report(Request $request, DataBreach $dataBreach): RedirectResponse
    {
        abort_unless($dataBreach->mustBeReported(), 409, 'Only a breach assessed as risking people’s rights is reported.');
        $data = $request->validateWithBag('report', [
            'reported_at' => ['required', 'date', 'before_or_equal:now', 'after_or_equal:'.$dataBreach->discovered_at->toDateString()],
            'regulator_reference' => ['required', 'string', 'max:60'],
            'late_reason' => ['nullable', 'string', 'max:500'],
        ], [
            'reported_at.before_or_equal' => 'That time hasn’t come yet.',
            'regulator_reference.required' => 'Add the reference the regulator gave you.',
        ]);

        $reportedAt = Carbon::parse($data['reported_at']);
        if ($reportedAt->gt($dataBreach->reportBy()) && blank($data['late_reason'] ?? null)) {
            throw ValidationException::withMessages(['late_reason' => 'That’s more than 72 hours after it was discovered: say why it was late.'])->errorBag('report');
        }

        $this->updateWhileOpen($dataBreach, [
            'reported_at' => $reportedAt,
            'regulator_reference' => trim($data['regulator_reference']),
            'late_reason' => $reportedAt->gt($dataBreach->reportBy()) ? trim($data['late_reason']) : null,
        ], fn (Builder $query) => $query->whereIn('risk', ['risk', 'high']));

        return redirect()->route('data-breaches.show', $dataBreach)->with('status', 'Recorded as reported.');
    }

    public function tell(Request $request, DataBreach $dataBreach): RedirectResponse
    {
        abort_unless($dataBreach->mustTellPeople(), 409, 'Only a high-risk breach needs the people affected told.');
        $data = $request->validateWithBag('tell', [
            'people_told_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$dataBreach->discovered_at->toDateString()],
        ], ['people_told_on.before_or_equal' => 'That date hasn’t come yet.']);

        $this->updateWhileOpen($dataBreach, ['people_told_on' => $data['people_told_on']], fn (Builder $query) => $query->where('risk', 'high'));

        return redirect()->route('data-breaches.show', $dataBreach)->with('status', 'Recorded that the people affected were told.');
    }

    public function close(Request $request, DataBreach $dataBreach): RedirectResponse
    {
        $data = $request->validateWithBag('close', [
            'lessons' => ['required', 'string', 'max:1000'],
        ], ['lessons.required' => 'Say what was learnt and what changes, so it doesn’t happen again.']);

        // Checked with it locked, so a reassessment saved at the same moment
        // can't let it close without the report or the people being told.
        DB::connection($dataBreach->getConnectionName())->transaction(function () use ($dataBreach, $data): void {
            $current = DataBreach::whereKey($dataBreach->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->status === 'open', 409, 'This breach has been closed; reload the page.');
            if ($current->stillToDo() !== []) {
                throw ValidationException::withMessages(['lessons' => 'Before closing it: '.lcfirst(implode(' ', $current->stillToDo()))])->errorBag('close');
            }

            $this->updateWhileOpen($dataBreach, ['status' => 'closed', 'closed_on' => today(), 'lessons' => trim($data['lessons'])]);
        });

        return redirect()->route('data-breaches.show', $dataBreach)->with('status', 'Closed.');
    }

    /**
     * Saves only while the breach is still open, and still meets $also (for
     * example still assessed as needing a report), so someone closing or
     * reassessing it at the same moment isn't overwritten.
     *
     * @param  array<string, mixed>  $changes
     * @param  (callable(Builder<DataBreach>): mixed)|null  $also
     */
    private function updateWhileOpen(DataBreach $dataBreach, array $changes, ?callable $also = null): void
    {
        $attributes = $dataBreach->newInstance()->forceFill($changes)->getAttributes();
        $changed = DataBreach::whereKey($dataBreach->id)->where('status', 'open')->when($also, $also)->update([...$attributes, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'This breach has been closed or reassessed; reload the page.');

        $dataBreach->forceFill($changes)->syncOriginal();
    }
}
