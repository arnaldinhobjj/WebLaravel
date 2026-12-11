<?php

namespace App\Http\Controllers;

use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\User;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Health surveillance: who needs which checks (hearing, skin, lungs and so
 * on), the outcome of each and when the next is due. Confidential to HR.
 */
class HealthSurveillanceController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'Everyone enrolled'];

    /** Order for the attention tab: referrals first, then overdue, never checked and due soon. */
    private const ORDER = ['refer' => 0, 'overdue' => 1, 'never' => 2, 'due' => 3, 'ok' => 4];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';

        $enrolments = HealthSurveillanceEnrolment::withLastChecks(HealthSurveillanceEnrolment::with('user:id,name,job_title')->get());
        $counts = $enrolments->countBy(fn (HealthSurveillanceEnrolment $enrolment): string => $enrolment->status());
        $enrolments = $enrolments
            ->when($tab === 'attention', fn ($all) => $all->filter(fn (HealthSurveillanceEnrolment $enrolment): bool => $enrolment->status() !== 'ok'))
            ->sortBy(fn (HealthSurveillanceEnrolment $enrolment): string => ($tab === 'attention' ? self::ORDER[$enrolment->status()] : '').$enrolment->user->name.$enrolment->kind)
            ->values();

        return view('health-surveillance.index', [
            'tab' => $tab,
            'enrolments' => $enrolments,
            'counts' => $counts,
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(User $person): View
    {
        return view('health-surveillance.show', [
            'person' => $person,
            'enrolments' => HealthSurveillanceEnrolment::withLastChecks(HealthSurveillanceEnrolment::whereBelongsTo($person)->orderBy('kind')->get()),
            'checks' => HealthSurveillanceCheck::whereBelongsTo($person)->with('recordedBy')->orderByDesc('checked_on')->orderByDesc('id')->get(),
        ]);
    }

    public function storeEnrolment(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('enrol', [
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'kind' => ['required', Rule::in(array_keys(HealthSurveillanceCheck::KINDS)),
                Rule::unique(HealthSurveillanceEnrolment::class, 'kind')->where('user_id', (int) $request->input('user_id'))],
            'reason' => ['nullable', 'string', 'max:200'],
        ], ['kind.unique' => 'They’re already enrolled for that check.']);

        HealthSurveillanceEnrolment::create($data);

        return redirect()->route('health-surveillance.show', $data['user_id'])
            ->with('status', 'Enrolled for '.mb_strtolower(HealthSurveillanceCheck::kindLabel($data['kind'])).' checks. Record their baseline check when it’s done.');
    }

    public function destroyEnrolment(HealthSurveillanceEnrolment $enrolment): RedirectResponse
    {
        $enrolment->delete();

        return redirect()->route('health-surveillance.show', $enrolment->user_id)
            ->with('status', 'They no longer need '.mb_strtolower(HealthSurveillanceCheck::kindLabel($enrolment->kind)).' checks. Past checks are kept.');
    }

    public function storeCheck(Request $request, User $person): RedirectResponse
    {
        $enrolled = HealthSurveillanceEnrolment::whereBelongsTo($person)->pluck('kind')->all();
        $data = $request->validateWithBag('check', [
            'kind' => ['required', Rule::in($enrolled)],
            'checked_on' => ['required', 'date', 'before_or_equal:today'],
            'outcome' => ['required', Rule::in(array_keys(HealthSurveillanceCheck::OUTCOMES))],
            'next_due_on' => ['nullable', 'date', 'after:checked_on'],
            'provider' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000', 'required_unless:outcome,fit'],
        ], [
            'kind.in' => 'Enrol them for this check first.',
            'checked_on.before_or_equal' => 'The check can’t be in the future.',
            'next_due_on.after' => 'The next check has to be after this one.',
            'notes.required_unless' => 'Say what the restrictions are or why they were referred.',
        ]);

        $nextDueOn = $data['next_due_on'] ?? CarbonImmutable::parse($data['checked_on'])->addMonthsNoOverflow(HealthSurveillanceCheck::KINDS[$data['kind']]['months'])->toDateString();
        $check = HealthSurveillanceCheck::create([...$data, 'user_id' => $person->id, 'next_due_on' => $nextDueOn, 'recorded_by_id' => CurrentUser::get()->id]);

        return redirect()->route('health-surveillance.show', $person)->with('status', $check->outcome === 'refer'
            ? 'Check recorded. Follow up the referral; record the outcome as a new check.'
            : "Check recorded. Next one due {$check->next_due_on->format('j M Y')}.");
    }
}
