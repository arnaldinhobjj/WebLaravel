<?php

namespace App\Console\Commands;

use App\Http\Controllers\DrivingLicenceController;
use App\Http\Controllers\RightToWorkController;
use App\Models\AccessReview;
use App\Models\AfterHoursRequest;
use App\Models\AlarmActivation;
use App\Models\AsbestosItem;
use App\Models\Audit;
use App\Models\AuditFinding;
use App\Models\BackupJob;
use App\Models\Building;
use App\Models\BuildingCertificate;
use App\Models\CardTransaction;
use App\Models\CctvRequest;
use App\Models\ChangeRequest;
use App\Models\CleaningArea;
use App\Models\CompanyEvent;
use App\Models\Complaint;
use App\Models\ContinuityPlan;
use App\Models\Contract;
use App\Models\ContractorVisit;
use App\Models\CorrectiveAction;
use App\Models\CourierBooking;
use App\Models\CustomerReturn;
use App\Models\DataBreach;
use App\Models\DataRequest;
use App\Models\Defibrillator;
use App\Models\DeliveryDiscrepancy;
use App\Models\DockBooking;
use App\Models\DseAssessment;
use App\Models\EmergencyLight;
use App\Models\Equipment;
use App\Models\EvacuationPlan;
use App\Models\FgasUnit;
use App\Models\FireAlarmTest;
use App\Models\FireDoor;
use App\Models\FireExtinguisher;
use App\Models\FireRiskAssessment;
use App\Models\Forklift;
use App\Models\ForkliftOperator;
use App\Models\Fridge;
use App\Models\Gift;
use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\InsuranceClaim;
use App\Models\InsurancePolicy;
use App\Models\InterestConfirmation;
use App\Models\InterestDeclaration;
use App\Models\Invoice;
use App\Models\ItRenewal;
use App\Models\Ladder;
use App\Models\LeaverChecklist;
use App\Models\LeaveRequest;
use App\Models\LegalRequirement;
use App\Models\LevSystem;
use App\Models\LiftingEquipment;
use App\Models\LockupCheck;
use App\Models\LoneWorkSession;
use App\Models\MaintenanceTask;
use App\Models\MeetingAction;
use App\Models\OnCallWeek;
use App\Models\OneToOne;
use App\Models\PackagingMovement;
use App\Models\Parcel;
use App\Models\PatAppliance;
use App\Models\PenaltyCharge;
use App\Models\PestSighting;
use App\Models\PestVisit;
use App\Models\PpeIssue;
use App\Models\PressureSystem;
use App\Models\Probation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\RackingRun;
use App\Models\RetentionRule;
use App\Models\Risk;
use App\Models\SafetyStation;
use App\Models\ServiceOutage;
use App\Models\ShiftSwap;
use App\Models\SiteInduction;
use App\Models\SoftwareSubscription;
use App\Models\StockBatch;
use App\Models\Substance;
use App\Models\SupplierCertificate;
use App\Models\SupplierReturn;
use App\Models\SupplyRequest;
use App\Models\Timesheet;
use App\Models\TrainingRecord;
use App\Models\TrainingRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WaterOutlet;
use App\Models\WhistleblowingReport;
use App\Models\WorkOrder;
use App\Models\YardTrailer;
use App\Notifications\DueDateReminder;
use App\Services\SafetyCover;
use App\Services\SafetyWeek;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

#[Signature('reminders:send {--lone-working : Only check for lone workers who have missed a check-in} {--fridges : Only check for fridges with no reading yet today}')]
#[Description('Puts reminders in the bell for contract notice dates, warranties, training, corrective actions, supplier certificates, vehicle MOTs and services, fire alarm tests, PPE, substance reviews, post waiting to be collected, extinguisher services, overdue cleaning and water checks, site inductions running out, equipment calibration, missed lone-worker check-ins, on-call weeks, supplies requests waiting, pest control visits, meeting actions, risk reviews, maintenance tasks, supplier invoices, overdue work orders, PAT retests, DSE assessments, dock bookings, return-to-work interviews, asbestos re-inspections, lifting equipment examinations, unread fridges, out-of-hours requests waiting, emergency lights, fire doors, ladders, defibrillators, eyewash stations and spill kits needing attention, and leavers’ last days')]
class SendDueDateReminders extends Command
{
    /** Days before a contract's notice-by date to remind its owner. */
    public const CONTRACT_MILESTONES = [30, 7, 0];

    /** Days before a warranty ends to remind the holder and equipment managers. */
    public const WARRANTY_MILESTONES = [60, 14];

    /** Days before a training certificate runs out to remind the person who holds it. */
    public const TRAINING_MILESTONES = [30, 7];

    /** Days before a corrective action is due to remind its owner. */
    public const ACTION_MILESTONES = [3, 0];

    /** Days before a supplier certificate runs out to remind supplier managers. */
    public const SUPPLIER_CERTIFICATE_MILESTONES = [30, 7];

    /** Days before a vehicle's MOT or service to remind fleet managers and the driver. */
    public const VEHICLE_MILESTONES = [30, 7, 0];

    /** Days before PPE should be replaced to remind the person and PPE managers. */
    public const PPE_MILESTONES = [14, 0];

    /** Days before a substance's yearly review to remind its owner and substance editors. */
    public const SUBSTANCE_MILESTONES = [30, 0];

    /** Days before an extinguisher's yearly service to remind fire safety editors. */
    public const EXTINGUISHER_MILESTONES = [30, 0];

    /** Days before a site induction runs out to remind the person and whoever runs inductions. */
    public const INDUCTION_MILESTONES = [30, 7, 0];

    /** Days before equipment is due calibrating to remind equipment editors. */
    public const CALIBRATION_MILESTONES = [30, 7, 0];

    /** Days before an on-call week to remind the person. */
    public const ON_CALL_MILESTONES = [3, 0];

    /** Days before the next pest control visit to remind facilities. */
    public const PEST_VISIT_MILESTONES = [7, 0];

    /** Days before a meeting action is due that its owner is reminded. */
    public const MEETING_ACTION_MILESTONES = [3, 0];

    /** Days after a meeting action was due that its owner is chased, once. */
    public const MEETING_ACTION_OVERDUE_DAYS = 1;

    /** Days before a risk's next review that whoever reviews it is reminded. */
    public const RISK_REVIEW_MILESTONES = [7, 0];

    /** Days after a risk's review date that whoever reviews it is chased, once. */
    public const RISK_REVIEW_OVERDUE_DAYS = 1;

    /** Days before a maintenance task is due that its assignee is reminded. */
    public const MAINTENANCE_MILESTONES = [3, 0];

    /** Tasks done more often than this many days are only chased once overdue, not reminded ahead. */
    public const MAINTENANCE_REMIND_AHEAD_MIN_DAYS = 7;

    /** Days after a maintenance task was due that its assignee is chased, once. */
    public const MAINTENANCE_OVERDUE_DAYS = 1;

    /** Days before an unpaid supplier invoice is due that finance is reminded. */
    public const INVOICE_MILESTONES = [3, 0];

    /** Days after an unpaid supplier invoice was due that finance is chased, once. */
    public const INVOICE_OVERDUE_DAYS = 1;

    /** Days after a work order was due that its assignee is chased, once. */
    public const WORK_ORDER_OVERDUE_DAYS = 1;

    /** Days before a PAT retest is due that it joins the list for the testers. */
    public const PAT_RETEST_DAYS = 14;

    /** Days before someone's DSE assessment is a year old that they are reminded. */
    public const DSE_MILESTONES = [14, 0];

    /** Days before an asbestos re-inspection is due that it joins the list. */
    public const ASBESTOS_DAYS = 14;

    /** Days before a LOLER thorough examination is due that it joins the list. */
    public const LIFTING_DAYS = 14;

    /** Days before a leaver's last day that people managers are reminded. */
    public const LEAVER_DAYS = 3;

    /** Days a submitted timesheet waits before its approver is reminded. */
    public const TIMESHEET_WAITING_DAYS = 2;

    /** Days before a shift that its offerer hears nobody has taken it. */
    public const SWAP_UNTAKEN_DAYS = 2;

    /** Days back a building's lock-ups are looked at to tell it is locked up routinely. */
    public const LOCKUP_ROUTINE_DAYS = 14;

    /** Days an alarm activation can stay without a cause before alarm editors are reminded. */
    public const ALARM_CAUSE_DAYS = 2;

    /** Days a CCTV request can wait for a decision before CCTV managers are reminded. */
    public const CCTV_WAITING_DAYS = 2;

    /**
     * The reminder groups the daily run sends, in order. Each runs on its own,
     * so one that fails is logged and the rest still go out. Lone workers are
     * left to the five-minute --lone-working run, so the two runs never race.
     *
     * @var list<string>
     */
    private const DAILY_REMINDERS = [
        'remindContractOwners', 'remindAboutWarranties', 'remindAboutTraining',
        'remindActionOwners', 'remindAboutSupplierCertificates', 'remindAboutVehicles',
        'remindAboutFireAlarmTest', 'remindAboutPpe', 'remindAboutSubstanceReviews',
        'remindAboutWaitingPost', 'remindAboutExtinguishers', 'remindAboutCleaning',
        'remindAboutWaterChecks', 'remindAboutInductions', 'remindAboutCalibration',
        'remindAboutOnCall', 'remindAboutWaitingSupplies', 'remindAboutPestVisit',
        'remindAboutMeetingActions', 'remindAboutRiskReviews', 'remindAboutMaintenanceTasks',
        'remindAboutSupplierInvoices', 'remindAboutOverdueWorkOrders', 'remindAboutPatRetests',
        'remindAboutDse', 'remindAboutDocksTomorrow', 'remindAboutReturnToWork',
        'remindAboutAsbestos', 'remindAboutLiftingEquipment', 'remindAboutOutOfHours',
        'remindAboutSafetyChecks', 'remindAboutSafetyRegisters', 'remindAboutLeavers',
        'remindAboutPeopleRegisters', 'remindManagers', 'remindAboutTimesheetsSwapsAndEvents',
        'remindAboutSecurityRegisters', 'remindAboutLogisticsRegisters', 'remindAboutFinanceRegisters',
        'remindAboutGovernanceRegisters', 'remindAboutItAndPlantRegisters', 'sendSafetyWeek',
    ];

    /** @var Collection<int, User>|null Everyone, with their permissions worked out, loaded once per run. */
    private ?Collection $people = null;

    public function handle(): int
    {
        $this->people = null;

        if ($this->option('fridges')) {
            $sent = $this->remindAboutFridges();
            $this->info("Sent {$sent} ".str('reminder')->plural($sent).'.');

            return self::SUCCESS;
        }

        if ($this->option('lone-working')) {
            $sent = $this->remindAboutLoneWorkers();
            $this->info("Sent {$sent} ".str('reminder')->plural($sent).'.');

            return self::SUCCESS;
        }

        $sent = 0;
        $failed = [];
        foreach (self::DAILY_REMINDERS as $reminders) {
            try {
                $sent += $this->{$reminders}();
            } catch (Throwable $exception) {
                report($exception);
                $failed[] = $reminders;
                $this->error("{$reminders} failed: {$exception->getMessage()}");
            }
        }
        $this->info("Sent {$sent} ".str('reminder')->plural($sent).'.');

        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }

    private function remindContractOwners(): int
    {
        $sent = 0;
        foreach (Contract::with(['owner', 'supplier'])->whereNotNull('owner_id')->get() as $contract) {
            $noticeBy = $contract->hasEnded() ? null : $contract->noticeBy();
            $milestone = $noticeBy === null ? null : $this->milestone($noticeBy, self::CONTRACT_MILESTONES);
            if ($milestone === null || $contract->owner === null) {
                continue;
            }

            $title = $milestone === 0
                ? "Today is the last day to give notice on {$contract->title}"
                : "Give notice on {$contract->title} by {$noticeBy->format('j M Y')} if you want it to end";
            $sent += $this->sendOnce(
                "contract:{$contract->id}:{$noticeBy->toDateString()}:{$milestone}",
                collect([$contract->owner]),
                new DueDateReminder($title, collect([$contract->supplier?->name, $contract->stateLabel()])->filter()->implode(' · '), route('contracts.show', $contract, false)),
            );
        }

        return $sent;
    }

    private function remindAboutWarranties(): int
    {
        $managers = null;
        $sent = 0;
        $ending = Equipment::with('assignedTo')->where('status', '!=', 'retired')
            ->whereBetween('warranty_ends_on', [today(), today()->addDays(max(self::WARRANTY_MILESTONES))])->get();

        foreach ($ending as $equipment) {
            $milestone = $this->milestone($equipment->warranty_ends_on, self::WARRANTY_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $managers ??= $this->peopleWhoCan('equipment.edit');
            $sent += $this->sendOnce(
                "warranty:{$equipment->id}:{$equipment->warranty_ends_on->toDateString()}:{$milestone}",
                $managers->concat([$equipment->assignedTo])->filter()->unique('id')->values(),
                new DueDateReminder(
                    "The warranty on {$equipment->label()} ends {$equipment->warranty_ends_on->format('j M Y')}",
                    'Report any faults before then.',
                    route('equipment.show', $equipment, false),
                ),
            );
        }

        return $sent;
    }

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

    private function remindAboutSupplierCertificates(): int
    {
        $managers = null;
        $sent = 0;
        $ending = SupplierCertificate::with('supplier')
            ->whereDate('expires_on', '>=', today())->whereDate('expires_on', '<=', today()->addDays(max(self::SUPPLIER_CERTIFICATE_MILESTONES)))->get();

        foreach ($ending as $certificate) {
            $milestone = $this->milestone($certificate->expires_on, self::SUPPLIER_CERTIFICATE_MILESTONES);
            if ($milestone === null || $certificate->supplier === null) {
                continue;
            }

            $managers ??= $this->peopleWhoCan('suppliers.edit');
            $sent += $this->sendOnce(
                "supplier-certificate:{$certificate->id}:{$certificate->expires_on->toDateString()}:{$milestone}",
                $managers,
                new DueDateReminder(
                    "{$certificate->supplier->name}’s {$certificate->typeLabel()} runs out {$certificate->expires_on->format('j M Y')}",
                    'Ask them for the renewed certificate.',
                    route('suppliers.show', $certificate->supplier_id, false).'#certificates',
                ),
            );
        }

        return $sent;
    }

    /**
     * MOTs and services coming up, and once more when one is missed.
     */
    private function remindAboutVehicles(): int
    {
        $managers = null;
        $sent = 0;
        $limit = today()->addDays(max(self::VEHICLE_MILESTONES) + 1)->toDateString();
        $vehicles = Vehicle::with(['driver.tags', 'driver.department.tags'])->where('status', 'active')
            ->where(fn ($due) => $due->where('mot_due_on', '<', $limit)->orWhere('service_due_on', '<', $limit))->get();

        foreach ($vehicles as $vehicle) {
            foreach (['mot_due_on' => 'MOT', 'service_due_on' => 'service'] as $column => $what) {
                $date = $vehicle->{$column};
                $milestone = $date === null ? null : ($date->lt(today()) ? 'overdue' : $this->milestone($date, self::VEHICLE_MILESTONES));
                if ($milestone === null) {
                    continue;
                }

                $managers ??= $this->peopleWhoCan('fleet.edit');
                $driver = $vehicle->driver?->hasPermission('fleet.view') ? [$vehicle->driver] : [];
                $title = match ($milestone) {
                    'overdue' => "The {$what} on {$vehicle->registration} is overdue",
                    0 => "The {$what} on {$vehicle->registration} is due today",
                    default => "The {$what} on {$vehicle->registration} is due {$date->format('j M Y')}",
                };
                $sent += $this->sendOnce(
                    "vehicle-{$what}:{$vehicle->id}:{$date->toDateString()}:{$milestone}",
                    $managers->concat($driver)->unique('id')->values(),
                    new DueDateReminder($title, $milestone === 'overdue' ? "It was due {$date->format('j M Y')}. Keep the vehicle off the road until it is done." : $vehicle->make_model, route('fleet.show', $vehicle, false)),
                );
            }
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
     * Post that has been waiting longer than it should; the person it is for
     * is reminded once.
     */
    private function remindAboutWaitingPost(): int
    {
        $sent = 0;
        $waiting = Parcel::with('recipient')->whereNull('collected_at')
            ->where('received_at', '<', now()->subDays(Parcel::COLLECT_WITHIN_DAYS))->get();

        foreach ($waiting as $parcel) {
            if ($parcel->recipient === null) {
                continue;
            }

            $sent += $this->sendOnce(
                "parcel-waiting:{$parcel->id}",
                collect([$parcel->recipient]),
                new DueDateReminder('Your post is still waiting at reception', "{$parcel->label()}, in since {$parcel->received_at->format('j M')}.", route('mailroom.mine', [], false)),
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
     * Areas whose cleaning is overdue, once per missed due date, to whoever
     * runs the schedule. Areas never cleaned are left to the page.
     */
    private function remindAboutCleaning(): int
    {
        $managers = null;
        $sent = 0;
        foreach (CleaningArea::with('lastClean')->get() as $area) {
            $due = $area->dueOn();
            if ($due === null || ! $due->lt(today())) {
                continue;
            }

            $managers ??= $this->peopleWhoCan('cleaning.edit');
            $sent += $this->sendOnce(
                "cleaning-overdue:{$area->id}:{$due->toDateString()}",
                $managers,
                new DueDateReminder("{$area->name} is overdue a clean", "It was due on {$due->format('j M')} and was last cleaned {$area->lastClean->cleaned_at->format('j M')}.", route('cleaning.index', [], false).'#area-'.$area->id),
            );
        }

        return $sent;
    }

    /**
     * Outlets overdue a flush or temperature check, once per missed due date,
     * to the people who record them.
     */
    private function remindAboutWaterChecks(): int
    {
        $team = null;
        $sent = 0;
        foreach (WaterOutlet::with(['lastFlush', 'lastTemperature'])->get() as $outlet) {
            $overdue = array_filter([
                'flush' => $outlet->lastFlush !== null && $outlet->isFlushOverdue() ? $outlet->flushDueOn() : null,
                'temperature' => $outlet->lastTemperature !== null && $outlet->isTemperatureOverdue() ? $outlet->temperatureDueOn() : null,
            ]);
            foreach ($overdue as $kind => $due) {
                $team ??= $this->peopleWhoCan('water.log');
                $sent += $this->sendOnce(
                    "water-{$kind}:{$outlet->id}:{$due->toDateString()}",
                    $team,
                    new DueDateReminder($kind === 'flush' ? "{$outlet->name} is overdue a flush" : "{$outlet->name} is overdue a temperature check", "It was due on {$due->format('j M')}.", route('water.index', [], false).'#outlet-'.$outlet->id),
                );
            }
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
     * Equipment coming up for calibration, after its last one passed.
     */
    private function remindAboutCalibration(): int
    {
        $editors = null;
        $sent = 0;
        $equipment = Equipment::with('lastCalibration')->whereNotNull('calibration_every_months')->where('status', '!=', 'retired')
            ->whereHas('calibrations', fn ($query) => $query->whereDate('next_due_on', '>=', today())->whereDate('next_due_on', '<=', today()->addDays(max(self::CALIBRATION_MILESTONES))))->get();

        foreach ($equipment as $item) {
            $last = $item->lastCalibration;
            if ($last === null || ! $last->passed) {
                continue;
            }
            $milestone = $this->milestone($last->next_due_on, self::CALIBRATION_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $editors ??= $this->peopleWhoCan('equipment.edit');
            $when = $milestone === 0 ? 'today' : $last->next_due_on->format('j M Y');
            $sent += $this->sendOnce(
                "calibration:{$item->id}:{$last->next_due_on->toDateString()}:{$milestone}",
                $editors,
                new DueDateReminder("{$item->label()} is due calibrating {$when}", $last->calibrated_by ? "Last calibrated by {$last->calibrated_by}." : 'Book it in with the calibration lab.', route('equipment.show', $item, false).'#calibration'),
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
        $sent = 0;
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
     * Stores are told about supplies requests that have waited too long; a
     * new reminder only goes out when the list of waiting requests changes.
     */
    private function remindAboutWaitingSupplies(): int
    {
        $waiting = SupplyRequest::waiting()->where('created_at', '<', now()->subDays(SupplyRequest::WAITING_DAYS))->oldest()->get();
        if ($waiting->isEmpty()) {
            return 0;
        }

        $count = $waiting->count();
        $oldest = $waiting->first();

        return $this->sendOnce(
            'supplies-waiting:'.$waiting->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('supplies.edit'),
            new DueDateReminder("{$count} supplies ".str('request')->plural($count).' waiting more than '.SupplyRequest::WAITING_DAYS.' days', "The oldest is {$oldest->quantity} × {$oldest->item}, asked {$oldest->created_at->format('j M')}.", route('supplies.index', ['tab' => 'waiting'], false)),
        );
    }

    /**
     * The next pest control visit, booked at the last one.
     */
    private function remindAboutPestVisit(): int
    {
        $next = PestVisit::nextDueOn();
        $milestone = $next === null ? null : $this->milestone($next, self::PEST_VISIT_MILESTONES);
        if ($milestone === null) {
            return 0;
        }

        $open = PestSighting::open()->count();

        return $this->sendOnce(
            "pest-visit:{$next->toDateString()}:{$milestone}",
            $this->peopleWhoCan('pests.edit'),
            new DueDateReminder('Pest control visit '.($milestone === 0 ? 'today' : 'on '.$next->format('j M')), $open ? "{$open} open ".str('sighting')->plural($open).' to show the contractor.' : 'No open sightings.', route('pests.index', [], false)),
        );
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
     * Maintenance tasks coming due: three days before and on the day, and the
     * day after if still not done. Tasks done more often than weekly are only
     * chased once overdue. The assignee is reminded when they can see
     * maintenance; otherwise, or when nobody is assigned, the planners.
     */
    private function remindAboutMaintenanceTasks(): int
    {
        $sent = 0;
        $planners = null;
        $tasks = MaintenanceTask::with('assignee.tags', 'assignee.department.tags')
            ->whereDate('next_due_on', '>=', today()->subDays(self::MAINTENANCE_OVERDUE_DAYS))->whereDate('next_due_on', '<=', today()->addDays(max(self::MAINTENANCE_MILESTONES)))->get();

        foreach ($tasks as $task) {
            $overdue = $task->next_due_on->lt(today());
            $milestone = match (true) {
                $overdue => 'overdue',
                $task->every_days < self::MAINTENANCE_REMIND_AHEAD_MIN_DAYS => null,
                default => $this->milestone($task->next_due_on, self::MAINTENANCE_MILESTONES),
            };
            if ($milestone === null) {
                continue;
            }

            $recipients = $task->assignee?->hasPermission('maintenance.view')
                ? collect([$task->assignee])
                : ($planners ??= $this->peopleWhoCan('maintenance.edit'));
            $title = match (true) {
                $overdue => "Maintenance overdue since {$task->next_due_on->format('j M')}: {$task->name}",
                $milestone === 0 => "Maintenance due today: {$task->name}",
                default => "Maintenance due {$task->next_due_on->format('j M')}: {$task->name}",
            };
            $sent += $this->sendOnce(
                "maintenance:{$task->id}:{$task->next_due_on->toDateString()}:{$milestone}",
                $recipients,
                new DueDateReminder($title, collect([$task->asset, $task->intervalLabel()])->filter()->implode(' · ').' · mark it done to set the next date.', route('maintenance.show', $task, false)),
            );
        }

        return $sent;
    }

    /**
     * Unpaid supplier invoices coming due: three days before, on the day,
     * and the day after if still unpaid. One waiting for approval goes to the
     * approvers other than whoever logged it; one approved goes to whoever
     * pays invoices. Disputed invoices wait on the supplier, so are left out.
     */
    private function remindAboutSupplierInvoices(): int
    {
        $sent = 0;
        $approvers = null;
        $payers = null;
        $invoices = Invoice::with('supplier')->whereIn('status', ['received', 'approved'])
            ->whereDate('due_on', '>=', today()->subDays(self::INVOICE_OVERDUE_DAYS))->whereDate('due_on', '<=', today()->addDays(max(self::INVOICE_MILESTONES)))->get();

        foreach ($invoices as $invoice) {
            $overdue = $invoice->due_on->lt(today());
            $milestone = $overdue ? 'overdue' : $this->milestone($invoice->due_on, self::INVOICE_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $toApprove = $invoice->status === 'received';
            $recipients = $toApprove
                ? ($approvers ??= $this->peopleWhoCan('invoices.approve'))->reject(fn (User $approver): bool => $approver->id === $invoice->logged_by_id)->values()
                : ($payers ??= $this->peopleWhoCan('invoices.edit'));
            $what = "invoice {$invoice->number}".($invoice->supplier !== null ? " from {$invoice->supplier->name}" : '');
            $title = match (true) {
                $overdue => 'Overdue since '.$invoice->due_on->format('j M').": {$what}",
                $milestone === 0 => "Due today: {$what}",
                default => 'Due '.$invoice->due_on->format('j M').": {$what}",
            };
            $sent += $this->sendOnce(
                "invoice:{$invoice->id}:{$invoice->due_on->toDateString()}:{$milestone}",
                $recipients,
                new DueDateReminder(ucfirst($title), PurchaseOrder::money($invoice->amount_cents).' · '.($toApprove ? 'approve it so it can be paid.' : 'approved, waiting to be paid.'), route('invoices.show', $invoice, false)),
            );
        }

        return $sent;
    }

    /**
     * Work orders still open the day after they were due, once. The assignee
     * is chased when they can see work orders; otherwise, or when nobody is
     * assigned, the planners.
     */
    private function remindAboutOverdueWorkOrders(): int
    {
        $sent = 0;
        $planners = null;
        $orders = WorkOrder::with('assignee.tags', 'assignee.department.tags')->active()
            ->whereDate('due_on', '>=', today()->subDays(self::WORK_ORDER_OVERDUE_DAYS))->whereDate('due_on', '<', today())->get();

        foreach ($orders as $order) {
            $recipients = $order->assignee?->hasPermission('work_orders.view')
                ? collect([$order->assignee])
                : ($planners ??= $this->peopleWhoCan('work_orders.edit'));
            $sent += $this->sendOnce(
                "work-order-overdue:{$order->id}:{$order->due_on->toDateString()}",
                $recipients,
                new DueDateReminder(
                    "Work order overdue since {$order->due_on->format('j M')}: {$order->title}",
                    (WorkOrder::PRIORITIES[$order->priority] ?? ucfirst($order->priority)).' priority, '.Str::lower(WorkOrder::STATUSES[$order->status] ?? $order->status).' · finish it or set a new due date.',
                    route('work-orders.show', $order, false),
                ),
            );
        }

        return $sent;
    }

    /**
     * Appliances in use that are overdue or due a PAT retest soon, as one list
     * for whoever tests them, once a week and again when the list changes.
     */
    private function remindAboutPatRetests(): int
    {
        $due = PatAppliance::inUse()->with('lastTest')->orderBy('asset_code')->get()
            ->filter(fn (PatAppliance $appliance): bool => ($appliance->lastTest?->passed ?? true) && $appliance->nextDueOn()->lte(today()->addDays(self::PAT_RETEST_DAYS)))
            ->sortBy(fn (PatAppliance $appliance): string => $appliance->nextDueOn()->toDateString().$appliance->asset_code)->values();
        if ($due->isEmpty()) {
            return 0;
        }

        $count = $due->count();
        $overdue = $due->filter(fn (PatAppliance $appliance): bool => $appliance->status() === 'overdue')->count();

        return $this->sendOnce(
            'pat-due:'.today()->format('o-W').':'.$due->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('pat.test'),
            new DueDateReminder(
                "{$count} ".str('appliance')->plural($count).' due a PAT retest',
                ($overdue ? "{$overdue} overdue. " : '').'First: '.$due->take(3)->map(fn (PatAppliance $appliance): string => $appliance->asset_code)->implode(', ').'.',
                route('pat.index', [], false),
            ),
        );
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
     * Tomorrow's dock bookings, for goods in to plan around.
     */
    private function remindAboutDocksTomorrow(): int
    {
        $tomorrow = today()->addDay();
        $bookings = DockBooking::with('dock')->whereDate('starts_at', $tomorrow)->orderBy('starts_at')->get();
        if ($bookings->isEmpty()) {
            return 0;
        }

        $count = $bookings->count();
        $first = $bookings->first();

        return $this->sendOnce(
            "docks-tomorrow:{$tomorrow->toDateString()}",
            $this->peopleWhoCan('docks.edit'),
            new DueDateReminder(
                "{$count} dock ".str('booking')->plural($count).' tomorrow',
                "First: {$first->haulier}, {$first->dock->name} at {$first->starts_at->format('H:i')}.",
                route('docks.index', ['date' => $tomorrow->toDateString()], false),
            ),
        );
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
     * Security registers: buildings locked up most days that had no
     * lock-up recorded on the last working day, alarm activations still
     * without a cause, CCTV requests waiting for a decision and released
     * copies kept past their date, contractors never signed out, and
     * penalty charges whose discount is about to end or that are overdue.
     */
    private function remindAboutSecurityRegisters(): int
    {
        $sent = 0;

        $lastWorkingDay = today()->subDay();
        while ($lastWorkingDay->isWeekend()) {
            $lastWorkingDay->subDay();
        }
        $routine = LockupCheck::query()->where('checked_at', '>=', $lastWorkingDay->copy()->subDays(self::LOCKUP_ROUTINE_DAYS))->where('checked_at', '<', $lastWorkingDay)->distinct()->pluck('building_id');
        $done = LockupCheck::query()->whereDate('checked_at', $lastWorkingDay)->pluck('building_id');
        $missed = Building::whereIn('id', $routine->diff($done)->values())->orderBy('name')->get();
        if ($missed->isNotEmpty()) {
            $sent += $this->sendOnce(
                "lockup-missed:{$lastWorkingDay->toDateString()}:".$missed->pluck('id')->implode(','),
                $this->peopleWhoCan('lockups.edit'),
                new DueDateReminder('No lock-up recorded on '.$lastWorkingDay->format('D j M'), $missed->pluck('name')->implode(', ').(count($missed) === 1 ? ' is' : ' are').' usually locked up and checked.', route('lock-up.index', [], false)),
            );
        }

        $alarmEditors = null;
        foreach (AlarmActivation::with('building')->where('cause', 'unknown')->where('activated_at', '<=', now()->subDays(self::ALARM_CAUSE_DAYS))->where('activated_at', '>=', now()->subDays(30))->get() as $activation) {
            $sent += $this->sendOnce(
                "alarm-cause-unknown:{$activation->id}",
                $alarmEditors ??= $this->peopleWhoCan('alarms.edit'),
                new DueDateReminder("Why did the alarm go off at {$activation->building?->name}?", 'On '.$activation->activated_at->format('D j M, H:i').'. False alarms count towards losing police response, so record the cause.', route('alarms.edit', $activation, false)),
            );
        }

        $cctvManagers = null;
        foreach (CctvRequest::query()->where('status', 'pending')->where('created_at', '<=', now()->subDays(self::CCTV_WAITING_DAYS))->get() as $cctv) {
            $sent += $this->sendOnce(
                "cctv-waiting:{$cctv->id}",
                ($cctvManagers ??= $this->peopleWhoCan('cctv.manage'))->reject(fn (User $person): bool => $person->id === $cctv->requested_by_id)->values(),
                new DueDateReminder("CCTV request waiting for a decision: {$cctv->cameras}", 'The recorder overwrites footage from '.$cctv->footage_from->format('j M').' on '.$cctv->footage_from->copy()->addDays(CctvRequest::RECORDER_DAYS)->format('j M').'.', route('cctv.show', $cctv, false)),
            );
        }
        foreach (CctvRequest::query()->where('status', 'released')->whereDate('keep_until', '<', today())->get() as $cctv) {
            $sent += $this->sendOnce(
                "cctv-copy-kept:{$cctv->id}",
                $cctvManagers ??= $this->peopleWhoCan('cctv.manage'),
                new DueDateReminder("Delete the CCTV copy given to {$cctv->released_to}", 'It was to be kept until '.$cctv->keep_until->format('j M Y').'.', route('cctv.show', $cctv, false)),
            );
        }

        $contractorEditors = null;
        foreach (ContractorVisit::with('host')->onSite()->where('signed_in_at', '<', today())->get() as $visit) {
            $sent += $this->sendOnce(
                "contractor-not-signed-out:{$visit->id}",
                ($contractorEditors ??= $this->peopleWhoCan('contractors.edit'))->concat([$visit->host])->filter()->unique('id')->values(),
                new DueDateReminder("{$visit->company} is still signed in", 'Since '.$visit->signed_in_at->format('D j M, H:i').'. Sign them out, or the fire roll call will look for them.', route('contractors.index', ['tab' => 'on_site'], false)),
            );
        }

        $fleet = null;
        foreach (PenaltyCharge::query()->where('status', 'open')->get() as $charge) {
            [$key, $title] = match (true) {
                $charge->discountEndingSoon() => ["penalty-discount:{$charge->id}", "Pay {$charge->reference} by {$charge->discount_until->format('j M')} for the discount"],
                $charge->isOverdue() => ["penalty-overdue:{$charge->id}", "{$charge->reference} for {$charge->registration} is overdue"],
                default => [null, null],
            };
            if ($key !== null) {
                $sent += $this->sendOnce(
                    $key,
                    $fleet ??= $this->peopleWhoCan('penalty_charges.edit'),
                    new DueDateReminder($title, PurchaseOrder::money($charge->amountDueCents()).' to '.$charge->issuer.'.', route('penalty-charges.edit', $charge, false)),
                );
            }
        }

        return $sent;
    }

    /**
     * Logistics: delivery discrepancies the supplier hasn't put right,
     * supplier returns not sent or not credited, packaging balances that
     * haven't moved, courier bookings waiting to be booked, missed or not
     * delivered, trailers left in the yard, batches about to expire or
     * past their date, and customer returns that haven't arrived or
     * haven't been inspected.
     */
    private function remindAboutLogisticsRegisters(): int
    {
        $sent = 0;

        $buyers = null;
        foreach (DeliveryDiscrepancy::with('supplier')->where('status', 'raised')->whereDate('raised_on', '<', today()->subDays(DeliveryDiscrepancy::CHASE_DAYS))->get() as $discrepancy) {
            $sent += $this->sendOnce(
                "discrepancy-chase:{$discrepancy->id}",
                $buyers ??= $this->peopleWhoCan('discrepancies.edit'),
                new DueDateReminder("Chase {$discrepancy->supplier?->name} about {$discrepancy->item}", 'Raised with them on '.$discrepancy->raised_on->format('j M').' and not put right yet.', route('discrepancies.edit', $discrepancy, false)),
            );
        }

        $returners = null;
        foreach (SupplierReturn::with('supplier')->whereIn('status', ['authorised', 'sent'])->get()->filter->isLate() as $return) {
            [$title, $detail] = $return->status === 'authorised'
                ? ["Send {$return->number()} back to {$return->supplier->name}", 'They authorised it on '.$return->authorised_on->format('j M').'.']
                : ["No credit yet for {$return->number()} from {$return->supplier->name}", 'Sent back on '.$return->sent_on->format('j M').'.'];
            $sent += $this->sendOnce(
                "supplier-return-late:{$return->id}:{$return->status}",
                $returners ??= $this->peopleWhoCan('supplier_returns.edit'),
                new DueDateReminder($title, $detail, route('supplier-returns.show', $return, false)),
            );
        }

        $idle = PackagingMovement::balances()->filter(fn (array $row): bool => $row['idle']);
        if ($idle->isNotEmpty()) {
            $packers = $this->peopleWhoCan('packaging.edit');
            foreach ($idle as $row) {
                $count = abs($row['balance']).' '.$row['type']->name;
                $sent += $this->sendOnce(
                    'packaging-idle:'.mb_strtolower($row['counterparty']).'|'.$row['type']->id.':'.$row['last_moved_on']->toDateString(),
                    $packers,
                    new DueDateReminder(
                        $row['balance'] > 0 ? "We still hold {$count} from {$row['counterparty']}" : "{$row['counterparty']} still holds {$count} of ours",
                        'Nothing has moved since '.$row['last_moved_on']->format('j M Y').($row['deposit_cents'] > 0 ? '; '.PurchaseOrder::money($row['deposit_cents']).' in deposits.' : '.'),
                        route('packaging.index', [], false),
                    ),
                );
            }
        }

        $couriers = null;
        foreach (CourierBooking::with('requestedBy')->whereIn('status', ['requested', 'booked', 'collected'])->get() as $booking) {
            [$key, $title, $detail, $toRequester] = match (true) {
                $booking->status === 'requested' && $booking->created_at->lt(today()) => [
                    "courier-unbooked:{$booking->id}", "Book a courier for {$booking->number()} to {$booking->recipient}",
                    'Asked for on '.$booking->created_at->format('j M').($booking->needed_by ? ', needed by '.$booking->needed_by->format('j M').'.' : '.'), false,
                ],
                $booking->missedCollection() => [
                    "courier-missed:{$booking->id}:{$booking->collection_on->toDateString()}", "{$booking->number()} to {$booking->recipient} wasn’t collected",
                    "{$booking->carrierLabel()} was booked to collect it on ".$booking->collection_on->format('j M').'.', true,
                ],
                $booking->needsChasing() => [
                    "courier-chase:{$booking->id}", "Chase {$booking->carrierLabel()} about {$booking->number()}",
                    'Collected on '.$booking->collection_on->format('j M').' and not delivered to '.$booking->recipient.' yet.', true,
                ],
                default => [null, null, null, false],
            };
            if ($key !== null) {
                $couriers ??= $this->peopleWhoCan('couriers.edit');
                $sent += $this->sendOnce(
                    $key,
                    $toRequester ? $couriers->concat([$booking->requestedBy])->filter()->unique('id')->values() : $couriers,
                    new DueDateReminder($title, $detail, route('couriers.show', $booking, false)),
                );
            }
        }

        $yard = null;
        foreach (YardTrailer::with('building')->onYard()->where('arrived_at', '<', now()->subHours(YardTrailer::DWELL_HOURS))->get() as $trailer) {
            $sent += $this->sendOnce(
                "yard-overstay:{$trailer->id}",
                $yard ??= $this->peopleWhoCan('yard.edit'),
                new DueDateReminder("{$trailer->trailer_number} has been in the yard since ".$trailer->arrived_at->format('D j M'), "{$trailer->haulier} at {$trailer->building?->name}. Send it on, or ask the haulier to collect it.", route('yard.index', [], false).'#trailer-'.$trailer->id),
            );
        }

        $stockKeepers = null;
        foreach (StockBatch::with(['item', 'warehouse'])->expiring()->orderBy('expires_on')->get() as $batch) {
            $milestone = $batch->isExpired() ? 'expired' : $this->milestone($batch->expires_on, [StockBatch::EXPIRING_DAYS, 7]);
            if ($milestone === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "batch-expiry:{$batch->id}:{$milestone}",
                $stockKeepers ??= $this->peopleWhoCan('stock.adjust'),
                new DueDateReminder(
                    $batch->isExpired() ? "Lot {$batch->lot_number} of {$batch->item->name} has expired" : "Lot {$batch->lot_number} of {$batch->item->name} expires on ".$batch->expires_on->format('j M'),
                    "{$batch->quantity} {$batch->item->unit} left in {$batch->warehouse->name}.",
                    route('stock.batches.expiring', [], false),
                ),
            );
        }

        $customerReturns = null;
        foreach (CustomerReturn::query()->whereIn('status', ['expected', 'received'])->get()->filter->isLate() as $return) {
            [$title, $detail] = $return->status === 'expected'
                ? ["{$return->number()} from {$return->customer} hasn’t arrived", 'Expected since '.$return->created_at->format('j M').'. Chase the customer, or cancel it.']
                : ["Inspect {$return->number()} from {$return->customer}", 'It came back on '.$return->received_on->format('j M').'.'];
            $sent += $this->sendOnce(
                "customer-return-late:{$return->id}:{$return->status}",
                $customerReturns ??= $this->peopleWhoCan('customer_returns.edit'),
                new DueDateReminder($title, $detail, route('customer-returns.show', $return, false)),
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
     * Out-of-hours requests for tonight that nobody has decided yet.
     */
    private function remindAboutOutOfHours(): int
    {
        [$from, $until] = AfterHoursRequest::tonight();
        $waiting = AfterHoursRequest::where('status', 'pending')->overlapping($from, $until)->with('user')->orderBy('starts_at')->get();
        if ($waiting->isEmpty()) {
            return 0;
        }

        $count = $waiting->count();

        return $this->sendOnce(
            'after-hours-waiting:'.today()->toDateString().':'.$waiting->pluck('id')->sort()->implode(','),
            $this->peopleWhoCan('after_hours.approve'),
            new DueDateReminder(
                "{$count} out-of-hours ".str('request')->plural($count).' for tonight waiting',
                $waiting->take(3)->map(fn (AfterHoursRequest $request): string => "{$request->user->name} from {$request->starts_at->format('H:i')}")->implode(', ').'.',
                route('after-hours.index', ['tab' => 'pending'], false),
            ),
        );
    }

    /**
     * Purchase requests and gifts waiting too long for a decision, card
     * payments not explained, subscriptions to decide on before their notice
     * date or that seem to have lapsed, insurance renewing or ended and
     * claims to chase, declined gifts not given back, declarations of
     * interest to review, and yearly confirmations that have run out.
     */
    private function remindAboutFinanceRegisters(): int
    {
        $sent = 0;
        $money = fn (int $cents): string => PurchaseOrder::money($cents);

        $buyers = null;
        foreach (PurchaseRequest::with('requestedBy')->where('status', 'pending')->get()->filter->isWaitingTooLong() as $purchase) {
            $sent += $this->sendOnce(
                "purchase-request-waiting:{$purchase->id}",
                $buyers ??= $this->peopleWhoCan('purchase_requests.manage'),
                new DueDateReminder("{$purchase->number()} is still waiting", "{$purchase->quantity} × {$purchase->item} for ".($purchase->requestedBy?->name ?? 'someone').', asked for on '.$purchase->created_at->format('j M').'.', route('purchase-requests.show', $purchase, false)),
            );
        }

        foreach (CardTransaction::with('card.holder')->whereIn('status', ['unexplained', 'queried'])->get()->filter->isOverdue() as $line) {
            $holder = $line->card?->holder;
            if ($holder !== null) {
                $sent += $this->sendOnce(
                    "card-explain:{$line->id}:{$line->status}",
                    collect([$holder]),
                    new DueDateReminder("Explain your card payment to {$line->merchant}", $line->amount().' on '.$line->spent_on->format('j M').($line->status === 'queried' ? ', queried by finance.' : '.'), route('company-cards.lines.show', $line, false)),
                );
            }
        }

        $subscriptionKeepers = null;
        foreach (SoftwareSubscription::with('owner')->where('status', 'active')->get() as $subscription) {
            $decideBy = $subscription->auto_renews ? $subscription->noticeBy() : $subscription->renews_on;
            [$key, $title, $detail] = match (true) {
                $subscription->isLapsed() => [
                    "subscription-lapsed:{$subscription->id}:{$subscription->renews_on->toDateString()}", "Did {$subscription->name} renew?",
                    'It was due to renew on '.$subscription->renews_on->format('j M').'. Mark it renewed or cancelled.',
                ],
                $decideBy->betweenIncluded(today(), today()->addDays(14)) => [
                    "subscription-decide:{$subscription->id}:{$subscription->renews_on->toDateString()}", "Keep {$subscription->name}?",
                    ($subscription->auto_renews ? 'It renews itself on '.$subscription->renews_on->format('j M').'; give notice by '.$decideBy->format('j M').' to stop it.' : 'It runs out on '.$subscription->renews_on->format('j M').'.')
                        .' '.$money($subscription->annualCents()).' a year'.($subscription->isUnderused() ? ", and only {$subscription->seats_used} of {$subscription->seats_total} licences are used." : '.'),
                ],
                default => [null, null, null],
            };
            if ($key !== null) {
                $subscriptionKeepers ??= $this->peopleWhoCan('subscriptions.edit');
                $sent += $this->sendOnce($key, $subscriptionKeepers->concat([$subscription->owner])->filter()->unique('id')->values(), new DueDateReminder($title, $detail, route('subscriptions.edit', $subscription, false)));
            }
        }

        $insurers = null;
        foreach (InsurancePolicy::with('owner')->whereDate('ends_on', '>=', today()->subDays(30))->whereDate('ends_on', '<=', today()->addDays(InsurancePolicy::RENEWING_DAYS))->get() as $policy) {
            $point = $policy->isExpired() ? null : $this->milestone($policy->ends_on, [InsurancePolicy::RENEWING_DAYS, 14]);
            [$key, $title, $detail] = match (true) {
                $policy->isExpired() => ["insurance-ended:{$policy->id}:{$policy->ends_on->toDateString()}", "{$policy->label()} has ended", 'Policy '.$policy->policy_number.' ended on '.$policy->ends_on->format('j M').'. Record the renewal, or the cover that replaced it.'],
                $point !== null => ["insurance-renewal:{$policy->id}:{$policy->ends_on->toDateString()}:{$point}", "{$policy->label()} renews on ".$policy->ends_on->format('j M'), 'Policy '.$policy->policy_number.', '.$money($policy->premium_cents).' last year. Get the renewal terms in.'],
                default => [null, null, null],
            };
            if ($key !== null) {
                $insurers ??= $this->peopleWhoCan('insurance.edit');
                $sent += $this->sendOnce($key, $insurers->concat([$policy->owner])->filter()->unique('id')->values(), new DueDateReminder($title, $detail, route('insurance.show', $policy, false)));
            }
        }

        foreach (InsuranceClaim::with(['policy.owner', 'recordedBy'])->whereIn('status', InsuranceClaim::OPEN_STATUSES)->get()->filter->needsChasing() as $claim) {
            $insurers ??= $this->peopleWhoCan('insurance.edit');
            $sent += $this->sendOnce(
                "insurance-claim-chase:{$claim->id}:{$claim->status}",
                $insurers->concat([$claim->policy?->owner, $claim->recordedBy])->filter()->unique('id')->values(),
                new DueDateReminder(
                    $claim->status === 'open' ? 'Submit the claim to '.($claim->policy?->insurer ?? 'the insurer') : 'Chase '.($claim->policy?->insurer ?? 'the insurer').' about claim '.($claim->claim_reference ?? '#'.$claim->id),
                    Str::limit($claim->description, 80).($claim->status === 'open' ? ' Happened on '.$claim->incident_on->format('j M').'.' : ' Submitted on '.$claim->submitted_on->format('j M').'.'),
                    route('insurance.show', $claim->insurance_policy_id, false),
                ),
            );
        }

        $giftDeciders = null;
        foreach (Gift::with('user')->whereIn('status', ['pending', 'declined'])->get() as $gift) {
            if ($gift->isPending() && $gift->created_at->lt(today()->subWeekdays(3))) {
                $giftDeciders ??= $this->peopleWhoCan('gifts.manage');
                $sent += $this->sendOnce(
                    "gift-waiting:{$gift->id}",
                    $giftDeciders->reject(fn (User $user): bool => $user->id === $gift->user_id)->values(),
                    new DueDateReminder("Decide on {$gift->user?->name}’s ".mb_strtolower($gift->kindLabel()), $gift->title().', '.$money($gift->value_cents).', declared on '.$gift->created_at->format('j M').'.', route('gifts.show', $gift, false)),
                );
            } elseif ($gift->isGiveBackOverdue() && $gift->user !== null) {
                $sent += $this->sendOnce(
                    "gift-give-back:{$gift->id}",
                    collect([$gift->user]),
                    new DueDateReminder('Give back the '.mb_strtolower($gift->kindLabel())." from {$gift->counterparty}", 'It was declined on '.$gift->decided_at->format('j M').'. Mark the day you gave it back.', route('gifts.show', $gift, false)),
                );
            }
        }

        $reviewers = null;
        foreach (InterestDeclaration::with('user')->whereNull('reviewed_at')->current()->where('created_at', '<', today()->subWeekdays(5))->get() as $declaration) {
            $reviewers ??= $this->peopleWhoCan('interests.manage');
            $sent += $this->sendOnce(
                "interest-review:{$declaration->id}",
                $reviewers->reject(fn (User $user): bool => $user->id === $declaration->user_id)->values(),
                new DueDateReminder("Review {$declaration->user?->name}’s declaration of interest", "{$declaration->kindLabel()}: {$declaration->party}, declared on ".$declaration->created_at->format('j M').'.', route('interests.index', ['tab' => 'review'], false)),
            );
        }

        // A yearly nudge for people whose confirmation has run out, and for
        // anyone with a current declaration who has never confirmed.
        $last = InterestConfirmation::query()->selectRaw('user_id, max(confirmed_on) as last_on')->groupBy('user_id')->pluck('last_on', 'user_id');
        $declared = InterestDeclaration::current()->distinct()->pluck('user_id')->filter();
        $since = today()->subDays(InterestDeclaration::CONFIRM_EVERY_DAYS)->toDateString();
        foreach (User::whereIn('id', $last->keys()->merge($declared)->unique()->values())->get() as $person) {
            $lastOn = $last->get($person->id) === null ? null : substr((string) $last->get($person->id), 0, 10);
            if ($lastOn !== null && $lastOn > $since) {
                continue;
            }
            $sent += $this->sendOnce(
                "interest-confirm:{$person->id}:".($lastOn ?? 'never'),
                collect([$person]),
                new DueDateReminder('Confirm your declarations of interest', $lastOn === null ? 'Please confirm that what you’ve declared is up to date.' : 'You last confirmed on '.Carbon::parse($lastOn)->format('j M Y').'; it’s needed once a year.', route('interests.index', ['tab' => 'mine'], false)),
            );
        }

        return $sent;
    }

    /**
     * Data requests and breach deadlines, retention reviews and disposals,
     * whistleblowing and complaint deadlines, audits and their findings,
     * legal evaluations and continuity tests. Whistleblowing bells only go
     * to those who handle concerns, never to whoever raised it, and carry
     * nothing but the reference.
     */
    private function remindAboutGovernanceRegisters(): int
    {
        $sent = 0;
        $everyoneWho = [];
        $peopleWho = function (string $permission) use (&$everyoneWho): Collection {
            return $everyoneWho[$permission] ??= $this->peopleWhoCan($permission);
        };
        $ownerOr = fn (?User $owner, string $permission): Collection => $owner !== null ? collect([$owner]) : $peopleWho($permission);
        // A stage for a date: 'late' once it has passed, else the reminder point it has reached.
        $stage = fn (CarbonInterface $due, array $points): string|int|null => $due->copy()->startOfDay()->lt(today()) ? 'late' : $this->milestone($due, $points);

        foreach (DataRequest::with('assignedTo')->where('status', 'open')->get() as $request) {
            $due = $request->dueOn();
            $point = $due === null ? null : $stage($due, [7, 0]);
            if ($point === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "data-request-due:{$request->id}:{$due->toDateString()}:{$point}",
                $point === 'late' ? $peopleWho('data_requests.edit')->concat([$request->assignedTo])->filter()->unique('id')->values() : $ownerOr($request->assignedTo, 'data_requests.edit'),
                new DueDateReminder(
                    $point === 'late' ? "{$request->reference()} is overdue" : "Answer {$request->reference()} by ".$due->format('j M'),
                    $request->kindLabel().' from '.$request->requester_name.($point === 'late' ? ', due on '.$due->format('j M').'.' : '.'),
                    route('data-requests.show', $request, false),
                ),
            );
        }

        foreach (DataBreach::with('handledBy')->where('status', 'open')->whereNull('reported_at')->get()->filter->mayNeedReporting() as $breach) {
            $late = $breach->reportBy()->isPast();
            if (! $late && $breach->reportBy()->gt(now()->addDay())) {
                continue;
            }
            $sent += $this->sendOnce(
                'data-breach-report:'.$breach->id.':'.($late ? 'late' : 'soon'),
                $peopleWho('breaches.manage')->concat([$breach->handledBy])->filter()->unique('id')->values(),
                new DueDateReminder(
                    ($breach->risk === null ? "Assess {$breach->reference()}" : "Report {$breach->reference()} to the regulator").($late ? ': the 72 hours are up' : ' by '.$breach->reportBy()->format('j M H:i')),
                    $breach->title.'. Found '.$breach->discovered_at->format('j M H:i').'.',
                    route('data-breaches.show', $breach, false),
                ),
            );
        }

        foreach (RetentionRule::with(['owner', 'lastDisposal'])->get() as $rule) {
            $kept = $rule->keepLabel().(filled($rule->from_event) ? ' from '.$rule->from_event : '');
            if ($rule->isReviewDue()) {
                $sent += $this->sendOnce(
                    "retention-review:{$rule->id}:{$rule->reviewDueOn()->toDateString()}",
                    $ownerOr($rule->owner, 'retention.edit'),
                    new DueDateReminder("Review the retention rule for {$rule->record}", 'Keep '.$kept.'. Check it still holds and mark it reviewed.', route('retention.show', $rule, false)),
                );
            }
            if ($rule->isDisposalDue()) {
                $sent += $this->sendOnce(
                    "retention-dispose:{$rule->id}:{$rule->nextDisposalOn()->toDateString()}",
                    $ownerOr($rule->owner, 'retention.edit'),
                    new DueDateReminder("Time to dispose of old {$rule->record}", 'Anything older than '.$kept.': '.mb_strtolower($rule->disposalLabel()).'. Record it once done.', route('retention.show', $rule, false)),
                );
            }
        }

        foreach (WhistleblowingReport::with('handler')->where('status', '!=', 'closed')->get() as $report) {
            $handlers = ($report->handler !== null ? collect([$report->handler]) : $peopleWho('whistleblowing.manage'))
                ->reject(fn (User $user): bool => $report->reporter_id !== null && $user->id === $report->reporter_id)->values();
            if ($report->acknowledged_at === null) {
                $point = $stage($report->acknowledgeBy(), [2]);
                if ($point !== null) {
                    $sent += $this->sendOnce(
                        "whistleblowing-acknowledge:{$report->id}:{$point}",
                        $handlers,
                        new DueDateReminder(
                            $point === 'late' ? "Concern {$report->reference} hasn’t been acknowledged" : "Acknowledge concern {$report->reference} by ".$report->acknowledgeBy()->format('j M'),
                            'Whoever raised it should hear within '.WhistleblowingReport::ACKNOWLEDGE_WITHIN_DAYS.' days that it has been received.',
                            route('whistleblowing.show', $report, false),
                        ),
                    );
                }

                continue;
            }
            $point = $stage($report->feedbackBy(), [14]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "whistleblowing-feedback:{$report->id}:{$point}",
                    $handlers,
                    new DueDateReminder(
                        $point === 'late' ? "Feedback on concern {$report->reference} is overdue" : "Give feedback on concern {$report->reference} by ".$report->feedbackBy()->format('j M'),
                        'Whoever raised it should hear what is being done within '.WhistleblowingReport::FEEDBACK_WITHIN_MONTHS.' months of it being acknowledged.',
                        route('whistleblowing.show', $report, false),
                    ),
                );
            }
        }

        foreach (Complaint::with('owner')->whereIn('status', ['open', 'escalated'])->get() as $complaint) {
            if ($complaint->isAcknowledgementLate()) {
                $sent += $this->sendOnce(
                    "complaint-acknowledge:{$complaint->id}",
                    $ownerOr($complaint->owner, 'complaints.edit'),
                    new DueDateReminder("Acknowledge {$complaint->reference()}", "{$complaint->summary}, from {$complaint->complainant}. It should have been acknowledged by ".$complaint->acknowledgeBy()->format('j M').'.', route('complaints.show', $complaint, false)),
                );
            }
            $point = $stage($complaint->respondBy(), [3, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "complaint-respond:{$complaint->id}:{$complaint->respondBy()->toDateString()}:{$point}",
                    $point === 'late' ? $peopleWho('complaints.edit')->concat([$complaint->owner])->filter()->unique('id')->values() : $ownerOr($complaint->owner, 'complaints.edit'),
                    new DueDateReminder(
                        $point === 'late' ? "{$complaint->reference()} is past its response date" : "Respond to {$complaint->reference()} by ".$complaint->respondBy()->format('j M'),
                        "{$complaint->summary}, from {$complaint->complainant}.",
                        route('complaints.show', $complaint, false),
                    ),
                );
            }
        }

        foreach (Audit::with('leadAuditor')->where('status', 'planned')->whereDate('planned_on', '<=', today()->addDays(7))->get() as $audit) {
            $late = $audit->isLate();
            $sent += $this->sendOnce(
                "audit-planned:{$audit->id}:{$audit->planned_on->toDateString()}:".($late ? 'late' : 'soon'),
                $late ? $peopleWho('audits.edit')->concat([$audit->leadAuditor])->filter()->unique('id')->values() : $ownerOr($audit->leadAuditor, 'audits.edit'),
                new DueDateReminder(
                    $late ? "Record the {$audit->title} audit" : "{$audit->title} audit on ".$audit->planned_on->format('D j M'),
                    $late ? 'It was planned for '.$audit->planned_on->format('j M').'. Record what was found, or cancel it.' : 'Get the evidence together and tell the people being audited.',
                    route('audits.show', $audit, false),
                ),
            );
        }

        foreach (AuditFinding::with(['owner', 'audit'])->whereNull('closed_on')->whereNotNull('due_on')->whereDate('due_on', '<', today())->get() as $finding) {
            $sent += $this->sendOnce(
                "audit-finding-overdue:{$finding->id}:{$finding->due_on->toDateString()}",
                $ownerOr($finding->owner, 'audits.edit'),
                new DueDateReminder('Close the finding from the '.($finding->audit?->title ?? 'internal').' audit', Str::limit($finding->description, 80).' Due on '.$finding->due_on->format('j M').'.', route('audits.show', $finding->audit_id, false)),
            );
        }

        foreach (LegalRequirement::with(['owner', 'latestEvaluation'])->get() as $requirement) {
            $point = $stage($requirement->evaluationDueOn(), [14, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "legal-evaluate:{$requirement->id}:{$requirement->evaluationDueOn()->toDateString()}:".($point === 'late' ? 0 : $point),
                    $ownerOr($requirement->owner, 'legal.edit'),
                    new DueDateReminder("Evaluate compliance with {$requirement->title}", $point === 14 ? 'Due by '.$requirement->evaluationDueOn()->format('j M').'.' : 'It’s due now.', route('legal.show', $requirement, false)),
                );
            }
        }

        foreach (ContinuityPlan::with(['owner', 'latestExercise'])->get() as $plan) {
            $point = $stage($plan->testDueOn(), [14, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "continuity-test:{$plan->id}:{$plan->testDueOn()->toDateString()}:".($point === 'late' ? 0 : $point),
                    $ownerOr($plan->owner, 'continuity.edit'),
                    new DueDateReminder("Test the continuity plan: {$plan->title}", ($point === 14 ? 'Due by '.$plan->testDueOn()->format('j M').'.' : 'It’s due now.').' Recovery target: '.$plan->recoveryLabel().'.', route('continuity.show', $plan, false)),
                );
            }
        }

        return $sent;
    }

    /**
     * IT and plant: changes waiting for approval as they come up, changes
     * finished but not closed, access reviews, domains and certificates
     * running out, backup checks and test restores due, outages still
     * open after a day, F-gas leak checks and pressure system examinations
     * due, and pressure repairs coming up to their date.
     */
    private function remindAboutItAndPlantRegisters(): int
    {
        $sent = 0;
        $everyoneWho = [];
        $peopleWho = function (string $permission) use (&$everyoneWho): Collection {
            return $everyoneWho[$permission] ??= $this->peopleWhoCan($permission);
        };
        $ownerOr = fn (?User $owner, string $permission): Collection => $owner !== null ? collect([$owner]) : $peopleWho($permission);
        $stage = fn (CarbonInterface $due, array $points): string|int|null => $due->copy()->startOfDay()->lt(today()) ? 'late' : $this->milestone($due, $points);

        foreach (ChangeRequest::with('requestedBy')->where('status', 'pending')->where('starts_at', '<=', now()->addDay())->get() as $change) {
            $late = $change->isLateForApproval();
            $sent += $this->sendOnce(
                "change-approval:{$change->id}:{$change->starts_at->toDateTimeString()}:".($late ? 'late' : 'soon'),
                $peopleWho('changes.manage')->reject(fn (User $user): bool => $user->id === $change->requested_by_id)->values(),
                new DueDateReminder(
                    $late ? "{$change->reference()} should have started and isn’t approved" : "{$change->reference()} starts ".$change->starts_at->format('j M H:i').' and isn’t approved yet',
                    $change->title.' ('.$change->system.').',
                    route('changes.show', $change, false),
                ),
            );
        }

        foreach (ChangeRequest::with('requestedBy')->where('status', 'approved')->where('ends_at', '<', now())->get() as $change) {
            $sent += $this->sendOnce(
                "change-close:{$change->id}",
                $ownerOr($change->requestedBy, 'changes.manage'),
                new DueDateReminder("Say how {$change->reference()} went", $change->title.' finished '.$change->ends_at->format('j M H:i').'. Close it as done or rolled back.', route('changes.show', $change, false)),
            );
        }

        foreach (AccessReview::with('reviewer')->where('status', 'open')->get() as $review) {
            $point = $stage($review->due_on, [7, 0]);
            if ($point === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "access-review:{$review->id}:{$review->due_on->toDateString()}:{$point}",
                $ownerOr($review->reviewer, 'access_reviews.edit'),
                new DueDateReminder(
                    $point === 'late' ? "The {$review->system} access review is overdue" : "Review who has access to {$review->system} by ".$review->due_on->format('j M'),
                    'Keep, remove or change each account, then complete it.',
                    route('access-reviews.show', $review, false),
                ),
            );
        }

        foreach (ItRenewal::with('owner')->where('status', 'active')->get() as $renewal) {
            $point = $stage($renewal->expires_on, $renewal->auto_renews ? [7] : [30, 7, 0]);
            if ($point === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "it-renewal:{$renewal->id}:{$renewal->expires_on->toDateString()}:{$point}",
                $ownerOr($renewal->owner, 'renewals.edit'),
                new DueDateReminder(
                    $point === 'late' ? "{$renewal->name} has expired" : "{$renewal->name} expires ".$renewal->expires_on->format('j M Y'),
                    $renewal->kindLabel().($renewal->auto_renews ? ', set to renew itself: check it has.' : '. Renew it and record the new expiry date.'),
                    route('renewals.show', $renewal, false),
                ),
            );
        }

        foreach (BackupJob::with(['owner', 'latestBackupCheck', 'latestRestoreTest'])->where('status', 'active')->get() as $job) {
            if ($job->isCheckDue()) {
                $sent += $this->sendOnce(
                    "backup-check:{$job->id}:{$job->checkDueOn()->toDateString()}",
                    $ownerOr($job->owner, 'backups.edit'),
                    new DueDateReminder("Check the {$job->name} backup ran", $job->frequencyLabel().' to '.$job->destination.'.', route('backups.show', $job, false)),
                );
            }
            if ($job->isRestoreTestDue()) {
                $sent += $this->sendOnce(
                    "backup-restore:{$job->id}:{$job->restoreTestDueOn()->toDateString()}",
                    $ownerOr($job->owner, 'backups.edit'),
                    new DueDateReminder("Test a restore from the {$job->name} backup", 'Due every '.$job->restore_test_every_months.' months. Record how long it took.', route('backups.show', $job, false)),
                );
            }
        }

        foreach (ServiceOutage::where('status', 'open')->where('started_at', '<=', now()->subDay())->get() as $outage) {
            $sent += $this->sendOnce(
                "outage-open:{$outage->id}:".today()->toDateString(),
                $peopleWho('outages.manage'),
                new DueDateReminder("{$outage->service} is still not working", $outage->impactLabel().' since '.$outage->started_at->format('j M H:i').'. Post an update, or resolve it if it’s fixed.', route('outages.show', $outage, false)),
            );
        }

        foreach (FgasUnit::with('lastCheck')->inUse()->get() as $unit) {
            $due = $unit->nextDueOn();
            $point = $due === null ? null : $stage($due, [30, 0]);
            if ($point === null) {
                continue;
            }
            $sent += $this->sendOnce(
                "fgas-check:{$unit->id}:{$due->toDateString()}:{$point}",
                $peopleWho('fgas.edit'),
                new DueDateReminder(
                    ($unit->status() === 'leak' ? "Follow-up leak check for {$unit->reference}" : "Leak check for {$unit->reference}").($point === 'late' ? ' is overdue' : ' due by '.$due->format('j M Y')),
                    $unit->name.': '.number_format($unit->tonnesCo2e(), 2).' tonnes CO2e of '.$unit->refrigerant.'.',
                    route('fgas.show', $unit, false),
                ),
            );
        }

        foreach (PressureSystem::with('lastExamination')->inUse()->get() as $system) {
            $due = $system->nextDueOn();
            $point = $due === null || $system->status() === 'unsafe' ? null : $stage($due, [30, 0]);
            if ($point !== null) {
                $sent += $this->sendOnce(
                    "pressure-exam:{$system->id}:{$due->toDateString()}:{$point}",
                    $peopleWho('pressure.edit'),
                    new DueDateReminder(
                        "Examination of {$system->reference}".($point === 'late' ? ' is overdue' : ' due by '.$due->format('j M Y')),
                        $system->name.', under written scheme '.$system->scheme_ref.'.',
                        route('pressure.show', $system, false),
                    ),
                );
            }
            $exam = $system->lastExamination;
            $repairs = $exam?->repairsOutstanding() && $exam->repairs_by !== null ? $stage($exam->repairs_by, [7]) : null;
            if ($repairs !== null) {
                $sent += $this->sendOnce(
                    "pressure-repairs:{$exam->id}:{$repairs}",
                    $peopleWho('pressure.edit'),
                    new DueDateReminder(
                        "Repairs to {$system->reference}".($repairs === 'late' ? ' are overdue' : ' due by '.$exam->repairs_by->format('j M Y')),
                        (string) $exam->findings,
                        route('pressure.show', $system, false),
                    ),
                );
            }
        }

        return $sent;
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

    /**
     * Everyone with a permission.
     *
     * @return Collection<int, User>
     */
    private function peopleWhoCan(string $permission): Collection
    {
        $this->people ??= User::withPermissionsLoaded(User::with(['tags', 'department.tags'])->get());

        return $this->people->filter(fn (User $user): bool => $user->hasPermission($permission))->values();
    }

    /**
     * The nearest reminder point the date has reached, e.g. 7 when it is 5
     * days away and the points are 30, 7 and 0. Null when it is further off
     * than every point or already past.
     *
     * @param  list<int>  $milestones
     */
    private function milestone(CarbonInterface $date, array $milestones): ?int
    {
        $daysLeft = (int) today()->diffInDays($date->copy()->startOfDay(), false);
        $reached = array_filter($milestones, fn (int $milestone): bool => $daysLeft >= 0 && $daysLeft <= $milestone);

        return $reached === [] ? null : min($reached);
    }

    /**
     * Sends the reminder unless one with the same key went out before. The key
     * is claimed before sending, so two runs at once can't both send it; if
     * sending fails the claim is let go, so the next run tries again. Keys
     * that list record IDs can outgrow the 120-character column, so a long
     * key is stored as its prefix and a hash of the whole key.
     *
     * @param  Collection<int, User>  $recipients
     */
    private function sendOnce(string $key, Collection $recipients, DueDateReminder $reminder): int
    {
        if (strlen($key) > 120) {
            $key = Str::limit(Str::before($key, ':'), 40, '').':'.hash('sha256', $key);
        }
        if ($recipients->isEmpty()) {
            return 0;
        }

        $sent = DB::connection(config('fortvale.connections.people'))->table('sent_reminders');
        try {
            $sent->clone()->insert(['reminder_key' => $key, 'sent_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return 0;
        }

        try {
            Notification::send($recipients, $reminder);
        } catch (Throwable $exception) {
            $sent->clone()->where('reminder_key', $key)->delete();

            throw $exception;
        }

        return $recipients->count();
    }
}
