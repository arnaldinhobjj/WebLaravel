<?php

namespace App\Console\Commands\Reminders;

use App\Http\Controllers\DrivingLicenceController;
use App\Http\Controllers\RightToWorkController;
use App\Models\CompanyEvent;
use App\Models\DseAssessment;
use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\LeaverChecklist;
use App\Models\LeaveRequest;
use App\Models\LoneWorkSession;
use App\Models\OnCallWeek;
use App\Models\OneToOne;
use App\Models\Probation;
use App\Models\ShiftSwap;
use App\Models\SiteInduction;
use App\Models\SosAlert;
use App\Models\Timesheet;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\SosAlerts;
use Illuminate\Console\Command;

/**
 * The daily reminders for people: training, inductions, lone working, on call, DSE, return to work, people registers, managers, timesheets, shift swaps and events, and leavers.
 * Used by the reminders:send command, whose constants and helpers they use.
 */
trait RemindsAboutPeople
{
    /**
     * Certificates running out, unless the person has already done the course again.
     */
    private function remindAboutTraining(): int
    {
        $sent = 0;
        $ending = TrainingRecord::with(['user', 'course'])
            ->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(max(self::TRAINING_MILESTONES)))
            ->whereNotExists(fn ($newer) => $newer->from('training_records as newer')
                ->whereColumn('newer.user_id', 'training_records.user_id')
                ->whereColumn('newer.training_course_id', 'training_records.training_course_id')
                ->whereColumn('newer.completed_on', '>', 'training_records.completed_on'))
            ->get();

        foreach ($ending as $record) {
            $milestone = $this->milestone($record->expires_on, self::TRAINING_MILESTONES);
            if ($milestone === null || $record->user === null) {
                continue;
            }

            $sent += $this->sendOnce(
                "training:{$record->id}:{$record->expires_on->toDateString()}:{$milestone}",
                collect([$record->user]),
                new DueDateReminder(
                    "Your {$record->course->name} certificate runs out {$record->expires_on->format('j M Y')}",
                    'Book a refresher before then.',
                    route('training.index', [], false),
                ),
            );
        }

        return $sent;
    }

    /**
     * Site inductions running out: the member of staff, and whoever records
     * inductions (who also books contractors back in).
     */
    private function remindAboutInductions(): int
    {
        $leads = null;
        $sent = 0;
        $due = SiteInduction::with('user')->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(max(self::INDUCTION_MILESTONES)))->get();

        foreach ($due as $induction) {
            $milestone = $this->milestone($induction->expires_on, self::INDUCTION_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $leads ??= $this->peopleWhoCan('inductions.edit');
            $person = $induction->user !== null ? [$induction->user] : [];
            $when = $milestone === 0 ? 'today' : 'on '.$induction->expires_on->format('j M Y');
            $sent += $this->sendOnce(
                "induction:{$induction->id}:{$induction->expires_on->toDateString()}:{$milestone}",
                $leads->concat($person)->unique('id')->values(),
                new DueDateReminder("{$induction->name()}’s site induction runs out {$when}", $induction->isContractor() ? "Contractor from {$induction->company}. Book a refresher before they are next on site." : 'Book a refresher induction.', route('inductions.index', ['q' => $induction->name()], false)),
            );
        }

        return $sent;
    }

    /**
     * Lone workers who have missed a check-in or their finish time: the
     * monitors are told once for each missed check-in. Runs every five minutes
     * with --lone-working, and not in the daily run, so the two never race.
     */
    private function remindAboutLoneWorkers(): int
    {
        $monitors = null;
        $sent = $this->remindAboutSosAlerts();
        foreach (LoneWorkSession::active()->with('user')->get() as $session) {
            if (! $session->isOverdue()) {
                continue;
            }

            $monitors ??= $this->peopleWhoCan('lone_working.monitor');
            $due = $session->nextCheckInDue();
            $what = $due->equalTo($session->expected_end_at) ? 'should have finished' : 'has missed a check-in';
            $sent += $this->sendOnce(
                "lone-work-overdue:{$session->id}:{$due->timestamp}",
                $monitors->reject(fn (User $monitor): bool => $monitor->id === $session->user_id)->values(),
                new DueDateReminder("{$session->user->name} {$what}", "Working alone at {$session->location}, due {$due->format('H:i')}. Call {$session->phone}.", route('lone-working.index', [], false)),
            );
        }

        return $sent;
    }

    /**
     * An SOS that nobody has said they are dealing with is sent to the bell
     * again every five minutes (the email went when it was raised).
     */
    private function remindAboutSosAlerts(): int
    {
        $sent = 0;
        foreach (SosAlert::open()->whereNull('acknowledged_at')->where('raised_at', '<=', now()->subMinutes(4))->with(['user', 'session'])->get() as $alert) {
            $round = intdiv((int) $alert->raised_at->diffInMinutes(now()), 5);
            if ($round < 1 || ! $this->markSent("sos:{$alert->id}:{$round}")) {
                continue;
            }
            $sent += app(SosAlerts::class)->alert($alert, email: false);
        }

        return $sent;
    }

    /**
     * Whoever is on call is reminded a few days before their week and on the
     * Monday it starts.
     */
    private function remindAboutOnCall(): int
    {
        $sent = 0;
        $weeks = OnCallWeek::with('user')->whereDate('week_starting', '>=', today())->whereDate('week_starting', '<=', today()->addDays(max(self::ON_CALL_MILESTONES)))->get();
        foreach ($weeks as $week) {
            $milestone = $this->milestone($week->week_starting, self::ON_CALL_MILESTONES);
            if ($milestone === null || $week->user === null) {
                continue;
            }

            $range = $week->week_starting->format('j M').' to '.$week->week_starting->copy()->addDays(6)->format('j M');
            $sent += $this->sendOnce(
                "on-call:{$week->id}:{$week->user_id}:{$milestone}",
                collect([$week->user]),
                new DueDateReminder($milestone === 0 ? "You’re on call from today, {$range}" : "You’re on call next week, {$range}", 'Keep your phone charged and with you.', route('on-call.index', [], false)),
            );
        }

        return $sent;
    }

    /**
     * Everyone whose latest DSE assessment is about to be, or is now, a year old.
     */
    private function remindAboutDse(): int
    {
        $sent = 0;
        $latest = DseAssessment::with('user')->orderByDesc('completed_on')->orderByDesc('id')->get()->unique('user_id');

        foreach ($latest as $assessment) {
            $milestone = $this->milestone($assessment->nextDueOn(), self::DSE_MILESTONES);
            if ($milestone === null || $assessment->user === null) {
                continue;
            }

            $sent += $this->sendOnce(
                "dse:{$assessment->id}:{$milestone}",
                collect([$assessment->user]),
                new DueDateReminder(
                    $milestone === 0 ? 'Your DSE assessment is due today' : "Your DSE assessment is due {$assessment->nextDueOn()->format('j M')}",
                    'Your last one was on '.$assessment->completed_on->format('j M Y').'. It takes a couple of minutes.',
                    route('dse.index', [], false),
                ),
            );
        }

        return $sent;
    }

    /**
     * Sick leave that has ended without a return-to-work interview, as one
     * list for whoever approves leave, again whenever the list changes.
     */
    private function remindAboutReturnToWork(): int
    {
        $waiting = LeaveRequest::awaitingReturnToWork()->with('user')->orderBy('ends_on')->get();
        if ($waiting->isEmpty()) {
            return 0;
        }

        $count = $waiting->count();

        return $this->sendOnce(
            'return-to-work:'.$waiting->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('leave.approve'),
            new DueDateReminder(
                "{$count} return-to-work ".str('interview')->plural($count).' to hold',
                'Back from sick leave: '.$waiting->take(3)->map(fn (LeaveRequest $leave): string => $leave->user->name)->implode(', ').'.',
                route('return-to-work.index', [], false),
            ),
        );
    }

    /**
     * Weekly nudges to whoever runs each people register: right-to-work
     * follow-ups, driver checks, health surveillance, probations (HR) and
     * approved training waiting to be booked.
     */
    private function remindAboutPeopleRegisters(): int
    {
        $week = today()->format('o-W');
        $rightToWork = User::with('lastRightToWorkCheck')->orderBy('name')->get(['id', 'name'])
            ->filter(fn (User $person): bool => RightToWorkController::statusOf($person) !== 'ok');
        $drivers = DrivingLicenceController::drivers()->filter(fn (User $person): bool => DrivingLicenceController::statusOf($person) !== 'ok');
        $health = HealthSurveillanceEnrolment::withLastChecks(HealthSurveillanceEnrolment::with('user:id,name')->get())
            ->filter(fn (HealthSurveillanceEnrolment $enrolment): bool => $enrolment->status() !== 'ok')->sortBy('user.name');
        $probations = Probation::with(['user', 'reviews'])->whereNull('outcome')->orderBy('ends_on')->get()
            ->filter(fn (Probation $probation): bool => $probation->status() !== 'on_track');
        $toBook = TrainingRequest::with(['user', 'course'])->where('status', 'approved')->orderBy('decided_at')->get();

        // [key, what needs action (id => label), how many are worst, who looks after it, one, many, what to do, what to call the worst, page]
        $registers = [
            ['right-to-work', $rightToWork->mapWithKeys(fn (User $person): array => [$person->id => $person->name]),
                $rightToWork->filter(fn (User $person): bool => RightToWorkController::statusOf($person) !== 'due')->count(),
                'right_to_work.edit', 'right-to-work check', 'right-to-work checks', 'missing or due a follow-up', 'missing or run out', 'right-to-work.index'],
            ['driver-checks', $drivers->mapWithKeys(fn (User $person): array => [$person->id => $person->name]),
                $drivers->filter(fn (User $person): bool => DrivingLicenceController::statusOf($person) !== 'due')->count(),
                'driving_licences.edit', 'driver', 'drivers', 'needing a licence check', 'overdue, missing or not to drive', 'driving-licences.index'],
            ['health-surveillance', $health->mapWithKeys(fn (HealthSurveillanceEnrolment $enrolment): array => [$enrolment->id => $enrolment->user->name.' '.mb_strtolower(HealthSurveillanceCheck::kindLabel($enrolment->kind))]),
                $health->filter(fn (HealthSurveillanceEnrolment $enrolment): bool => $enrolment->status() !== 'due')->count(),
                'health_surveillance.edit', 'health check', 'health checks', 'to arrange or follow up', 'overdue, never done or referred', 'health-surveillance.index'],
            ['probation', $probations->mapWithKeys(fn (Probation $probation): array => [$probation->id => $probation->user->name]),
                $probations->filter(fn (Probation $probation): bool => $probation->status() === 'overdue')->count(),
                'probation.view_all', 'probation', 'probations', 'with a review due', 'past their end date', 'probation.index'],
            ['training-to-book', $toBook->mapWithKeys(fn (TrainingRequest $request): array => [$request->id => "{$request->user->name} {$request->name()}"]), 0,
                'training_requests.manage', 'approved training request', 'approved training requests', 'to book', '', 'training-requests.index'],
        ];

        $sent = 0;
        foreach ($registers as [$key, $due, $bad, $permission, $one, $many, $todo, $badLabel, $page]) {
            if ($due->isEmpty()) {
                continue;
            }

            $count = $due->count();
            $sent += $this->sendOnce(
                "{$key}-due:{$week}:".$due->keys()->sort()->implode(','),
                $this->peopleWhoCan($permission),
                new DueDateReminder(
                    "{$count} ".($count === 1 ? $one : $many)." {$todo}",
                    ($bad ? "{$bad} {$badLabel}. " : '').'First: '.$due->take(3)->implode(', ').'.',
                    route($page, [], false),
                ),
            );
        }

        return $sent;
    }

    /**
     * Managers hear about their own reports: a probation review coming due,
     * a training request waiting for them, and (weekly) appraisals and
     * one-to-ones that are overdue.
     */
    private function remindManagers(): int
    {
        $sent = 0;

        foreach (Probation::with(['user.manager', 'reviews'])->whereNull('outcome')->get() as $probation) {
            $status = $probation->status();
            $manager = $probation->user->manager;
            if ($status === 'on_track' || $manager === null) {
                continue;
            }

            $title = match ($status) {
                'midpoint_due' => "{$probation->user->name}’s midpoint probation review is due",
                'final_due' => "{$probation->user->name}’s probation ends {$probation->ends_on->format('j M Y')}: hold the end review",
                default => "{$probation->user->name}’s probation ended {$probation->ends_on->format('j M Y')} without an end review",
            };
            $sent += $this->sendOnce(
                "probation-review:{$probation->id}:{$status}:{$probation->ends_on->toDateString()}",
                collect([$manager]),
                new DueDateReminder($title, $status === 'midpoint_due' ? 'Talk through how they’re getting on and write it up.' : 'Pass, extend or end it at the end review.', route('probation.show', $probation, false)),
            );
        }

        foreach (TrainingRequest::with(['user.manager', 'course'])->where('status', 'pending')->get() as $request) {
            if ($request->user->manager === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "training-request:{$request->id}",
                collect([$request->user->manager]),
                new DueDateReminder("{$request->user->name} asked for training: {$request->name()}", 'Approve or decline it.', route('training-requests.show', $request, false)),
            );
        }

        $week = today()->format('o-W');
        $reports = User::with(['manager', 'lastAppraisal', 'lastOneToOne', 'lastMeeting'])->whereNotNull('manager_id')->orderBy('name')->get();
        foreach ($reports->groupBy('manager_id') as $team) {
            $manager = $team->first()->manager;
            $late = $team->filter(fn (User $person): bool => OneToOne::appraisalStatus($person) === 'overdue' || OneToOne::oneToOneStatus($person) === 'overdue');
            if ($manager === null || $late->isEmpty()) {
                continue;
            }

            $count = $late->count();
            $sent += $this->sendOnce(
                "one-to-ones-due:{$manager->id}:{$week}:".$late->pluck('id')->sort()->implode(','),
                collect([$manager]),
                new DueDateReminder(
                    "{$count} ".($count === 1 ? 'person in your team is' : 'people in your team are').' overdue an appraisal or one-to-one',
                    'First: '.$late->take(3)->pluck('name')->implode(', ').'.',
                    route('appraisals.index', [], false),
                ),
            );
        }

        return $sent;
    }

    /**
     * Timesheets left in draft after their week, submitted ones waiting two
     * days for a decision, taken shift swaps for rota planners, offers
     * nobody has taken two days before the shift, and events tomorrow for
     * everyone going.
     */
    private function remindAboutTimesheetsSwapsAndEvents(): int
    {
        $sent = 0;

        $lastWeek = today()->startOfWeek()->subWeek();
        foreach (Timesheet::with('user')->where('status', 'draft')->whereDate('week_starts_on', '<=', $lastWeek)->get() as $timesheet) {
            $sent += $this->sendOnce(
                "timesheet-unsubmitted:{$timesheet->id}",
                collect([$timesheet->user])->filter(),
                new DueDateReminder("Submit your timesheet for the week of {$timesheet->week_starts_on->format('j M')}", 'It’s still a draft, so it can’t be approved.', route('timesheets.index', ['week' => $timesheet->week_starts_on->toDateString()], false)),
            );
        }

        $approvers = null;
        foreach (Timesheet::with('user.manager')->where('status', 'submitted')->where('submitted_at', '<=', now()->subDays(self::TIMESHEET_WAITING_DAYS))->get() as $timesheet) {
            $recipients = $timesheet->user?->manager
                ? collect([$timesheet->user->manager])
                : ($approvers ??= $this->peopleWhoCan('timesheets.approve'))->reject(fn (User $person): bool => $person->id === $timesheet->user_id)->values();
            $sent += $this->sendOnce(
                "timesheet-waiting:{$timesheet->id}",
                $recipients,
                new DueDateReminder("{$timesheet->user?->name}’s timesheet is waiting for approval", "Week of {$timesheet->week_starts_on->format('j M')}, submitted {$timesheet->submitted_at->format('j M')}.", route('timesheets.show', $timesheet, false)),
            );
        }

        $planners = null;
        foreach (ShiftSwap::with(['shift', 'from', 'takenBy'])->where('status', 'taken')->get() as $swap) {
            $planners ??= $this->peopleWhoCan('shifts.edit');
            $sent += $this->sendOnce(
                "shift-swap-taken:{$swap->id}",
                $planners->reject(fn (User $person): bool => in_array($person->id, [$swap->from_user_id, $swap->taken_by_id], true))->values(),
                new DueDateReminder("Shift swap to approve: {$swap->shift?->starts_at->format('D j M')}", "{$swap->takenBy?->name} has taken {$swap->from?->name}’s shift.", route('shift-swaps.index', ['tab' => 'approve'], false)),
            );
        }

        $untaken = ShiftSwap::with(['shift', 'from'])->where('status', 'offered')
            ->whereHas('shift', fn ($shift) => $shift->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDays(self::SWAP_UNTAKEN_DAYS)))->get();
        foreach ($untaken as $swap) {
            $sent += $this->sendOnce(
                "shift-swap-untaken:{$swap->id}",
                collect([$swap->from])->filter(),
                new DueDateReminder("Nobody has taken your shift on {$swap->shift->starts_at->format('D j M')} yet", 'It’s still yours unless someone takes it and a rota planner approves.', route('shift-swaps.index', ['tab' => 'mine'], false)),
            );
        }

        $tomorrow = today()->addDay();
        foreach (CompanyEvent::with('signups.user')->whereNull('cancelled_at')->whereDate('starts_at', $tomorrow)->get() as $event) {
            $sent += $this->sendOnce(
                "event-tomorrow:{$event->id}",
                $event->signups->where('status', 'going')->pluck('user')->filter()->values(),
                new DueDateReminder("Tomorrow: {$event->title}", $event->starts_at->format('H:i').($event->location ? " at {$event->location}" : '').'. Can’t make it? Let the next person have your place.', route('events.show', $event, false)),
            );
        }

        return $sent;
    }

    /**
     * Leavers three days before and on their last day, while tasks are
     * left on their checklist or the registers say they still have things
     * to hand back.
     */
    private function remindAboutLeavers(): int
    {
        $leavers = LeaverChecklist::with('user')->withCount(['items as left_count' => fn ($query) => $query->whereNull('done_at')])
            ->where('leaves_on', '>=', today()->toDateString())->where('leaves_on', '<', today()->addDays(self::LEAVER_DAYS + 1)->toDateString())->get();

        $sent = 0;
        foreach ($leavers as $checklist) {
            $milestone = $this->milestone($checklist->leaves_on, [self::LEAVER_DAYS, 0]);
            $holdings = $checklist->holdings();
            if ($milestone === null || $checklist->user === null || ($checklist->left_count === 0 && $holdings === [])) {
                continue;
            }

            $name = $checklist->user->name;
            $sent += $this->sendOnce(
                "leaver:{$checklist->id}:{$milestone}",
                $this->peopleWhoCan('onboarding.edit'),
                new DueDateReminder(
                    $milestone === 0 ? "{$name}’s last day is today" : "{$name} leaves on {$checklist->leaves_on->format('D j M')}",
                    collect([
                        $checklist->left_count ? "{$checklist->left_count} ".str('task')->plural($checklist->left_count).' left' : null,
                        $holdings ? 'Still to hand back: '.collect($holdings)->take(3)->pluck('detail')->implode(', ').(count($holdings) > 3 ? ' and '.(count($holdings) - 3).' more' : '') : null,
                    ])->filter()->implode('. ').'.',
                    route('leavers.show', $checklist, false),
                ),
            );
        }

        return $sent;
    }
}
