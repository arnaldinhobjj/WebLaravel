<?php

namespace App\Console\Commands\Reminders;

use App\Models\AsbestosItem;
use App\Models\BuildingCertificate;
use App\Models\CorrectiveAction;
use App\Models\Defibrillator;
use App\Models\EmergencyLight;
use App\Models\Equipment;
use App\Models\EvacuationPlan;
use App\Models\FireAlarmTest;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\Forklift;
use App\Models\ForkliftOperator;
use App\Models\Fridge;
use App\Models\Incident;
use App\Models\InspectionSchedule;
use App\Models\Ladder;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\MeetingAction;
use App\Models\PpeIssue;
use App\Models\RackingRun;
use App\Models\Risk;
use App\Models\SafetyStation;
use App\Models\Substance;
use App\Notifications\DueDateReminder;
use App\Services\SafetyCover;
use App\Services\SafetyWeek;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * The daily reminders for health and safety: corrective and meeting actions, fire alarm tests, PPE, substances, extinguishers, risk reviews, RIDDOR reports, scheduled inspections, asbestos, lifting equipment, safety checks and registers, fridges and the safety week summary.
 * Used by the reminders:send command, whose constants and helpers they use.
 */
trait RemindsAboutSafety
{
    private function remindActionOwners(): int
    {
        $sent = 0;
        $due = CorrectiveAction::with('owner')->whereNull('done_at')->whereNotNull('owner_id')
            ->whereDate('due_on', '>=', today())->whereDate('due_on', '<=', today()->addDays(max(self::ACTION_MILESTONES)))->get();

        foreach ($due as $action) {
            $milestone = $this->milestone($action->due_on, self::ACTION_MILESTONES);
            if ($milestone === null || $action->owner === null) {
                continue;
            }

            $sent += $this->sendOnce(
                "action:{$action->id}:{$action->due_on->toDateString()}:{$milestone}",
                collect([$action->owner]),
                new DueDateReminder(
                    $milestone === 0 ? "{$action->title} is due today" : "{$action->title} is due {$action->due_on->format('j M Y')}",
                    'Corrective action · mark it done with a note when it is.',
                    route('corrective-actions.index', [], false),
                ),
            );
        }

        return $sent;
    }

    /**
     * The weekly fire alarm test, once it has been missed.
     */
    private function remindAboutFireAlarmTest(): int
    {
        $due = FireAlarmTest::nextDue();
        if ($due === null || ! $due->lt(today())) {
            return 0;
        }

        return $this->sendOnce(
            "fire-alarm-test:{$due->toDateString()}",
            $this->peopleWhoCan('fire_safety.edit'),
            new DueDateReminder('The weekly fire alarm test is overdue', "It was due {$due->format('j M Y')}.", route('fire-safety.index', [], false)),
        );
    }

    /**
     * Protective equipment still with someone and coming up for replacement.
     */
    private function remindAboutPpe(): int
    {
        $managers = null;
        $sent = 0;
        $due = PpeIssue::with('person')->whereNull('returned_on')
            ->whereDate('replace_by', '>=', today())->whereDate('replace_by', '<=', today()->addDays(max(self::PPE_MILESTONES)))->get();

        foreach ($due as $issue) {
            $milestone = $this->milestone($issue->replace_by, self::PPE_MILESTONES);
            if ($milestone === null || $issue->person === null) {
                continue;
            }

            $managers ??= $this->peopleWhoCan('ppe.edit');
            $when = $milestone === 0 ? 'today' : $issue->replace_by->format('j M Y');
            $sent += $this->sendOnce(
                "ppe:{$issue->id}:{$issue->replace_by->toDateString()}:{$milestone}",
                $managers->concat([$issue->person])->unique('id')->values(),
                new DueDateReminder("{$issue->person->name}’s {$issue->kindLabel()} should be replaced {$when}", $issue->label(), route('ppe.person', $issue->user_id, false)),
            );
        }

        return $sent;
    }

    /**
     * Substances still kept whose yearly assessment review is coming up.
     */
    private function remindAboutSubstanceReviews(): int
    {
        $editors = null;
        $sent = 0;
        $due = Substance::with('owner')->reviewDue()->whereNotNull('reviewed_on')->get();

        foreach ($due as $substance) {
            $date = $substance->reviewDueOn();
            $milestone = $this->milestone($date, self::SUBSTANCE_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $editors ??= $this->peopleWhoCan('substances.edit');
            $owner = $substance->owner?->hasPermission('substances.view') ? [$substance->owner] : [];
            $when = $milestone === 0 ? 'today' : $date->format('j M Y');
            $sent += $this->sendOnce(
                "substance-review:{$substance->id}:{$date->toDateString()}:{$milestone}",
                $editors->concat($owner)->unique('id')->values(),
                new DueDateReminder("The assessment for {$substance->name} is due a review {$when}", 'Check the safety data sheet is current and the controls still work.', route('substances.show', $substance, false)),
            );
        }

        return $sent;
    }

    /**
     * Extinguishers coming up for their yearly service.
     */
    private function remindAboutExtinguishers(): int
    {
        $wardens = null;
        $sent = 0;
        $due = FireExtinguisher::serviceDueBy(today()->addDays(max(self::EXTINGUISHER_MILESTONES)))->whereNotNull('last_serviced_on')->get();

        foreach ($due as $extinguisher) {
            $date = $extinguisher->serviceDueOn();
            $milestone = $this->milestone($date, self::EXTINGUISHER_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $wardens ??= $this->peopleWhoCan('fire_safety.edit');
            $when = $milestone === 0 ? 'today' : $date->format('j M Y');
            $sent += $this->sendOnce(
                "extinguisher-service:{$extinguisher->id}:{$date->toDateString()}:{$milestone}",
                $wardens,
                new DueDateReminder("Extinguisher {$extinguisher->code} is due a service {$when}", "{$extinguisher->typeName()} · {$extinguisher->location}", route('fire-safety.index', [], false).'#extinguishers'),
            );
        }

        return $sent;
    }

    /**
     * Meeting actions to their owners: a few days before, on the day, and the
     * day after if still open.
     */
    private function remindAboutMeetingActions(): int
    {
        $sent = 0;
        $actions = MeetingAction::open()->with(['owner', 'meeting'])->whereNotNull('owner_id')
            ->whereDate('due_on', '>=', today()->subDays(self::MEETING_ACTION_OVERDUE_DAYS))->whereDate('due_on', '<=', today()->addDays(max(self::MEETING_ACTION_MILESTONES)))->get();

        foreach ($actions as $action) {
            $overdue = $action->due_on->lt(today());
            $milestone = $overdue ? 'overdue' : $this->milestone($action->due_on, self::MEETING_ACTION_MILESTONES);
            if ($milestone === null || $action->owner === null) {
                continue;
            }

            $title = match (true) {
                $overdue => "Overdue since {$action->due_on->format('j M')}: {$action->description}",
                $milestone === 0 => "Due today: {$action->description}",
                default => "Due {$action->due_on->format('j M')}: {$action->description}",
            };
            $sent += $this->sendOnce(
                "meeting-action:{$action->id}:{$action->due_on->toDateString()}:{$milestone}",
                collect([$action->owner]),
                new DueDateReminder($title, "From {$action->meeting->title} · tick it off on the meeting when it’s done.", route('meetings.show', $action->meeting_id, false)),
            );
        }

        return $sent;
    }

    /**
     * Open risks coming up for review: a week before, on the day, and the day
     * after if still not reviewed. The owner is reminded when they can review
     * risks; otherwise, or when nobody owns it, everyone who can.
     */
    private function remindAboutRiskReviews(): int
    {
        $sent = 0;
        $reviewers = null;
        $risks = Risk::with('owner.tags', 'owner.department.tags')->where('status', 'open')
            ->whereDate('review_on', '>=', today()->subDays(self::RISK_REVIEW_OVERDUE_DAYS))->whereDate('review_on', '<=', today()->addDays(max(self::RISK_REVIEW_MILESTONES)))->get();

        foreach ($risks as $risk) {
            $overdue = $risk->review_on->lt(today());
            $milestone = $overdue ? 'overdue' : $this->milestone($risk->review_on, self::RISK_REVIEW_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $recipients = $risk->owner?->hasPermission('risks.edit')
                ? collect([$risk->owner])
                : ($reviewers ??= $this->peopleWhoCan('risks.edit'));
            $title = match (true) {
                $overdue => "Risk review overdue since {$risk->review_on->format('j M')}: {$risk->title}",
                $milestone === 0 => "Risk review due today: {$risk->title}",
                default => "Risk review due {$risk->review_on->format('j M')}: {$risk->title}",
            };
            $sent += $this->sendOnce(
                "risk-review:{$risk->id}:{$risk->review_on->toDateString()}:{$milestone}",
                $recipients,
                new DueDateReminder($title, ucfirst($risk->level()).' risk, scored '.$risk->score().' · review it to score it again and set the next date.', route('risks.show', $risk, false)),
            );
        }

        return $sent;
    }

    /**
     * Incidents reportable to HSE under RIDDOR and not reported yet: 5 and 2
     * days before the report is due, on the day, and once when it's late. The
     * investigator is reminded when they can edit incidents; otherwise everyone who can.
     */
    private function remindAboutRiddor(): int
    {
        $sent = 0;
        $investigators = null;
        $incidents = Incident::with('owner.tags', 'owner.department.tags')->whereNotNull('riddor_category')->where('riddor_category', '!=', 'none')
            ->whereNull('riddor_reported_on')->whereDate('occurred_at', '>=', today()->subDays(60))->get();

        foreach ($incidents as $incident) {
            $due = $incident->riddorDueOn();
            if ($due === null) {
                continue;
            }
            $overdue = $due->lt(today());
            $milestone = $overdue ? 'overdue' : $this->milestone($due, self::RIDDOR_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $recipients = $incident->owner?->hasPermission('incidents.edit')
                ? collect([$incident->owner])
                : ($investigators ??= $this->peopleWhoCan('incidents.edit'));
            $sent += $this->sendOnce(
                "riddor:{$incident->id}:{$due->toDateString()}:{$milestone}",
                $recipients,
                new DueDateReminder(
                    ($overdue ? "RIDDOR report overdue since {$due->format('j M')}" : ($milestone === 0 ? 'RIDDOR report due today' : "RIDDOR report due {$due->format('j M')}")).": #{$incident->id} {$incident->title}",
                    Incident::RIDDOR[$incident->riddor_category]['label'].'. Report it to HSE, then note the date on the incident.',
                    route('incidents.show', $incident, false).'#riddor',
                ),
            );
        }

        return $sent;
    }

    /**
     * Scheduled inspections: the day before, on the day, and once when
     * overdue. The assignee is reminded; with nobody assigned, everyone who
     * manages inspections.
     */
    private function remindAboutScheduledInspections(): int
    {
        $sent = 0;
        $managers = null;
        $schedules = InspectionSchedule::with(['template', 'assignee'])->whereDate('next_due_on', '<=', today()->addDays(max(self::SCHEDULED_INSPECTION_MILESTONES)))->get();

        foreach ($schedules as $schedule) {
            $overdue = $schedule->next_due_on->lt(today());
            $milestone = $overdue ? 'overdue' : $this->milestone($schedule->next_due_on, self::SCHEDULED_INSPECTION_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $recipients = $schedule->assignee?->isActive() ? collect([$schedule->assignee]) : ($managers ??= $this->peopleWhoCan('inspections.edit'));
            $title = match (true) {
                $overdue => "Inspection overdue since {$schedule->next_due_on->format('j M')}: {$schedule->template->name}",
                $milestone === 0 => "Inspection due today: {$schedule->template->name}",
                default => "Inspection due tomorrow: {$schedule->template->name}",
            };
            $sent += $this->sendOnce(
                "inspection-schedule:{$schedule->id}:{$schedule->next_due_on->toDateString()}:{$milestone}",
                $recipients,
                new DueDateReminder($title, collect([$schedule->location, $schedule->frequencyLabel()])->filter()->implode(' · '), route('inspections.schedule', [], false)),
            );
        }

        return $sent;
    }

    /**
     * Asbestos in place that is poor or damaged, or due or overdue a
     * re-inspection, once a week and again when the list changes.
     */
    private function remindAboutAsbestos(): int
    {
        $due = AsbestosItem::inPlace()->with('lastInspection')->orderBy('reference')->get()
            ->filter(fn (AsbestosItem $item): bool => $item->status() === 'damaged' || $item->nextDueOn()->lte(today()->addDays(self::ASBESTOS_DAYS)))->values();
        if ($due->isEmpty()) {
            return 0;
        }

        $count = $due->count();
        $damaged = $due->filter(fn (AsbestosItem $item): bool => $item->status() === 'damaged')->count();

        return $this->sendOnce(
            'asbestos-due:'.today()->format('o-W').':'.$due->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('asbestos.edit'),
            new DueDateReminder(
                "{$count} asbestos ".str('item')->plural($count).' to inspect',
                ($damaged ? "{$damaged} poor or damaged. " : '').'First: '.$due->take(3)->pluck('reference')->implode(', ').'.',
                route('asbestos.index', [], false),
            ),
        );
    }

    /**
     * Lifting equipment in use that failed, was never examined, has defects
     * or is due its LOLER examination, once a week and when the list changes.
     */
    private function remindAboutLiftingEquipment(): int
    {
        $due = LiftingEquipment::inUse()->with('lastExamination')->orderBy('reference')->get()
            ->filter(fn (LiftingEquipment $item): bool => in_array($item->status(), ['unsafe', 'repair_overdue', 'never', 'overdue', 'defects'], true)
                || $item->nextDueOn()?->lte(today()->addDays(self::LIFTING_DAYS)))->values();
        if ($due->isEmpty()) {
            return 0;
        }

        $count = $due->count();
        $stopped = $due->filter(fn (LiftingEquipment $item): bool => ! $item->isSafeToUse())->count();

        return $this->sendOnce(
            'lifting-due:'.today()->format('o-W').':'.$due->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('lifting.edit'),
            new DueDateReminder(
                "{$count} lifting ".str('item')->plural($count).' to examine or repair',
                ($stopped ? "{$stopped} not to be used. " : '').'First: '.$due->take(3)->pluck('reference')->implode(', ').'.',
                route('lifting.index', [], false),
            ),
        );
    }

    /**
     * Emergency lights, fire doors, ladders, defibrillators, eyewash
     * stations and spill kits in use that failed, ran out or are due or
     * overdue a check: one list per register to whoever looks after it,
     * once a week and again when the list changes.
     */
    private function remindAboutSafetyChecks(): int
    {
        // [key, items, who looks after them, one, many, what to do, the worst statuses, and what to call them, page]
        $registers = [
            ['emergency-lights', EmergencyLight::inUse()->with(['lastTest', 'lastAnnualTest']), 'fire_safety.edit', 'emergency light', 'emergency lights', 'to test or repair', ['failed'], 'failed', 'emergency-lighting.index'],
            ['fire-doors', FireDoor::inUse()->with('lastInspection'), 'fire_safety.edit', 'fire door', 'fire doors', 'to inspect or repair', ['failed'], 'failed', 'fire-doors.index'],
            ['ladders', Ladder::inUse()->with('lastInspection'), 'ladders.edit', 'ladder', 'ladders', 'to inspect or repair', ['failed'], 'failed and not to be used', 'ladders.index'],
            ['defibrillators', Defibrillator::inUse()->with('lastCheck'), 'defibrillators.edit', 'defibrillator', 'defibrillators', 'to check', ['failed', 'expired'], 'not ready', 'defibrillators.index'],
            ['safety-stations', SafetyStation::inUse()->with('lastCheck'), 'safety_stations.check', 'eyewash station or spill kit', 'eyewash stations and spill kits', 'to check', ['failed', 'expired'], 'failed or expired', 'safety-stations.index'],
        ];

        $sent = 0;
        foreach ($registers as [$key, $query, $permission, $one, $many, $todo, $worst, $worstLabel, $page]) {
            $due = $query->orderBy('reference')->get()->filter(fn (Model $item): bool => $item->status() !== 'ok')->values();
            if ($due->isEmpty()) {
                continue;
            }

            $count = $due->count();
            $bad = $due->filter(fn (Model $item): bool => in_array($item->status(), $worst, true))->count();
            $sent += $this->sendOnce(
                "{$key}-due:".today()->format('o-W').':'.$due->pluck('id')->sort()->implode(','),
                $this->peopleWhoCan($permission),
                new DueDateReminder(
                    "{$count} ".($count === 1 ? $one : $many)." {$todo}",
                    ($bad ? "{$bad} {$worstLabel}. " : '').'First: '.$due->take(3)->pluck('reference')->implode(', ').'.',
                    route($page, [], false),
                ),
            );
        }

        return $sent;
    }

    /**
     * The fire risk, certificate, racking, forklift, LEV, evacuation plan
     * and safety role registers: one bell per register to those who look
     * after it while anything needs action, sent again each week (each day
     * for safety role cover, which changes with leave) or when the list
     * changes.
     */
    private function remindAboutSafetyRegisters(): int
    {
        $week = today()->format('o-W');
        $assessments = FireRiskAssessment::currentByBuilding()->load('building')
            ->filter(fn (FireRiskAssessment $assessment): bool => $assessment->reviewStatus() !== 'ok' || $assessment->overdueActionCount() > 0);
        $certificates = BuildingCertificate::current()->filter(fn (BuildingCertificate $certificate): bool => $certificate->status() !== 'ok');
        $racking = RackingRun::inUse()->with(['lastInspection', 'lastExpertInspection', 'openDamages'])->orderBy('reference')->get()
            ->filter(fn (RackingRun $run): bool => $run->status() !== 'ok');
        $trucks = Forklift::inUse()->with('lastCheck')->orderBy('reference')->get()->filter(fn (Forklift $truck): bool => $truck->status() === 'failed');
        $licences = ForkliftOperator::with('user')->orderBy('expires_on')->get()->filter(fn (ForkliftOperator $operator): bool => $operator->status() !== 'ok');
        $extraction = LevSystem::inUse()->with('lastExamination')->orderBy('reference')->get()->filter(fn (LevSystem $system): bool => $system->status() !== 'ok');
        $plans = EvacuationPlan::with('user')->get()->filter(fn (EvacuationPlan $plan): bool => $plan->status() !== 'ok');
        $shortfalls = SafetyCover::shortfalls();

        // [key, period, what needs action (id => label), how many are worst, who looks after it, one, many, what to do, what to call the worst, page]
        $registers = [
            ['fire-risk', $week, $assessments->mapWithKeys(fn (FireRiskAssessment $assessment): array => [$assessment->id => $assessment->building->name]),
                $assessments->filter(fn (FireRiskAssessment $assessment): bool => $assessment->overdueActionCount() > 0)->count(),
                'fire_safety.edit', 'fire risk assessment', 'fire risk assessments', 'to review or act on', 'with overdue actions', 'fire-risk.index'],
            ['building-certificates', $week, $certificates->mapWithKeys(fn (BuildingCertificate $certificate): array => [$certificate->id => "{$certificate->building->name} {$certificate->label()}"]),
                $certificates->filter(fn (BuildingCertificate $certificate): bool => $certificate->status() !== 'expiring')->count(),
                'building_certificates.edit', 'building certificate', 'building certificates', 'to renew or put right', 'expired or unsatisfactory', 'building-certificates.index'],
            ['racking', $week, $racking->mapWithKeys(fn (RackingRun $run): array => [$run->id => $run->reference]),
                $racking->filter(fn (RackingRun $run): bool => $run->status() === 'red')->count(),
                'racking.edit', 'racking run', 'racking runs', 'to inspect or repair', 'with red damage, to keep out of use', 'racking.index'],
            ['forklifts', $week, $trucks->mapWithKeys(fn (Forklift $truck): array => [$truck->id => $truck->reference]), 0,
                'forklifts.edit', 'forklift', 'forklifts', 'off the road after a failed check', '', 'forklifts.index'],
            ['forklift-licences', $week, $licences->mapWithKeys(fn (ForkliftOperator $operator): array => [$operator->id => $operator->user->name]),
                $licences->filter(fn (ForkliftOperator $operator): bool => $operator->status() === 'expired')->count(),
                'forklifts.edit', 'forklift licence', 'forklift licences', 'expired or due for a refresher', 'expired', 'forklifts.index'],
            ['lev', $week, $extraction->mapWithKeys(fn (LevSystem $system): array => [$system->id => $system->reference]),
                $extraction->filter(fn (LevSystem $system): bool => $system->status() === 'failed')->count(),
                'lev.edit', 'extraction system', 'extraction systems', 'to examine or repair', 'failed', 'lev.index'],
            ['evacuation-plans', $week, $plans->mapWithKeys(fn (EvacuationPlan $plan): array => [$plan->id => $plan->user->name]),
                $plans->filter(fn (EvacuationPlan $plan): bool => $plan->status() === 'ended')->count(),
                'peeps.edit', 'evacuation plan', 'evacuation plans', 'to review', 'temporary and now ended', 'peeps.index'],
            ['safety-cover', today()->toDateString(), $shortfalls->mapWithKeys(fn (array $row): array => [$row['building']->id.'-'.$row['role']->id => "{$row['building']->name} {$row['role']->name}"]), 0,
                'safety_roles.edit', 'safety role', 'safety roles', 'short of cover today', '', 'safety-roles.index'],
        ];

        $sent = 0;
        foreach ($registers as [$key, $period, $due, $bad, $permission, $one, $many, $todo, $badLabel, $page]) {
            if ($due->isEmpty()) {
                continue;
            }

            $count = $due->count();
            $sent += $this->sendOnce(
                "{$key}-due:{$period}:".$due->keys()->sort()->implode(','),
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
     * Fridges in use with no reading yet today; run late morning.
     */
    private function remindAboutFridges(): int
    {
        $missing = Fridge::inUse()->with('lastReading')->orderBy('name')->get()
            ->filter(fn (Fridge $fridge): bool => $fridge->status() === 'missing')->values();
        if ($missing->isEmpty()) {
            return 0;
        }

        $count = $missing->count();

        return $this->sendOnce(
            'fridges-unread:'.today()->toDateString(),
            $this->peopleWhoCan('fridges.log'),
            new DueDateReminder(
                "{$count} ".str('fridge')->plural($count).' not read today',
                $missing->take(3)->pluck('name')->implode(', ').($count > 3 ? ' and more.' : '.'),
                route('fridges.index', [], false),
            ),
        );
    }

    /**
     * Last week's safety summary, in the bell of everyone who reads the
     * compliance report, on the first run of each week. Each person's line
     * counts only the registers they may see.
     */
    private function sendSafetyWeek(): int
    {
        $lastWeek = CarbonImmutable::today()->subWeek();
        $sent = 0;
        foreach ($this->peopleWhoCan('reports.compliance') as $user) {
            if (! SafetyWeek::isVisibleTo($user)) {
                continue;
            }
            $week = new SafetyWeek($user, $lastWeek);
            $sent += $this->sendOnce(
                "safety-week:{$week->start->toDateString()}:{$user->id}",
                collect([$user]),
                new DueDateReminder('Safety week of '.$week->start->format('j M'), $week->summary(), route('reports.safety-week', ['week' => $week->start->toDateString()], false)),
            );
        }

        return $sent;
    }
}
