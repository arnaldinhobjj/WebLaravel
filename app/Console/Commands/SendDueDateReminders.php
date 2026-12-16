<?php

namespace App\Console\Commands;

use App\Console\Commands\Reminders\RemindsAboutPeople;
use App\Console\Commands\Reminders\RemindsAboutPurchasingAndGovernance;
use App\Console\Commands\Reminders\RemindsAboutSafety;
use App\Console\Commands\Reminders\RemindsAboutSiteOperations;
use App\Console\Commands\Reminders\RemindsAboutTickets;
use App\Models\Building;
use App\Models\Contract;
use App\Models\Equipment;
use App\Models\Invoice;
use App\Models\Risk;
use App\Models\Substance;
use App\Models\Timesheet;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\DueDateReminder;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

#[Signature('reminders:send {--lone-working : Only check for lone workers who have missed a check-in} {--fridges : Only check for fridges with no reading yet today} {--ticket-targets : Only warn about tickets near or past their response targets}')]
#[Description('Puts reminders in the bell for contract notice dates, warranties, training, corrective actions, supplier certificates, vehicle MOTs and services, fire alarm tests, PPE, substance reviews, post waiting to be collected, extinguisher services, overdue cleaning and water checks, site inductions running out, equipment calibration, missed lone-worker check-ins, on-call weeks, supplies requests waiting, pest control visits, meeting actions, risk reviews, maintenance tasks, supplier invoices, overdue work orders, overdue tickets, PAT retests, DSE assessments, dock bookings, return-to-work interviews, asbestos re-inspections, lifting equipment examinations, unread fridges, out-of-hours requests waiting, emergency lights, fire doors, ladders, defibrillators, eyewash stations and spill kits needing attention, and leavers’ last days')]
class SendDueDateReminders extends Command
{
    use RemindsAboutPeople, RemindsAboutPurchasingAndGovernance, RemindsAboutSafety, RemindsAboutSiteOperations, RemindsAboutTickets;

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

    /** Days before a scheduled inspection is due that whoever does it is reminded. */
    public const SCHEDULED_INSPECTION_MILESTONES = [1, 0];

    /** Days before a RIDDOR report is due to HSE that the investigator is reminded. */
    public const RIDDOR_MILESTONES = [5, 2, 0];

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

    /** Days after a ticket was due that its assignee is chased, once. */
    public const TICKET_OVERDUE_DAYS = 1;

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
        'remindAboutMeetingActions', 'remindAboutRiskReviews', 'remindAboutRiddor', 'remindAboutScheduledInspections', 'remindAboutMaintenanceTasks',
        'remindAboutSupplierInvoices', 'remindAboutOverdueWorkOrders', 'remindAboutOverdueTickets', 'remindAboutPatRetests',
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

        if ($this->option('ticket-targets')) {
            $sent = $this->remindAboutTicketTargets();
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
     * Records that a reminder with this key went, for reminders sent some
     * other way than sendOnce(). False if it already went.
     */
    private function markSent(string $key): bool
    {
        try {
            DB::connection(config('fortvale.connections.people'))->table('sent_reminders')->insert(['reminder_key' => $key, 'sent_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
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
