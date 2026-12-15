<?php

namespace App\Console\Commands\Reminders;

use App\Models\AccessReview;
use App\Models\AfterHoursRequest;
use App\Models\AlarmActivation;
use App\Models\BackupJob;
use App\Models\Building;
use App\Models\CctvRequest;
use App\Models\ChangeRequest;
use App\Models\CleaningArea;
use App\Models\ContractorVisit;
use App\Models\CourierBooking;
use App\Models\CustomerReturn;
use App\Models\DeliveryDiscrepancy;
use App\Models\DockBooking;
use App\Models\Equipment;
use App\Models\FgasUnit;
use App\Models\ItRenewal;
use App\Models\LockupCheck;
use App\Models\MaintenanceTask;
use App\Models\PackagingMovement;
use App\Models\Parcel;
use App\Models\PatAppliance;
use App\Models\PenaltyCharge;
use App\Models\PestSighting;
use App\Models\PestVisit;
use App\Models\PressureSystem;
use App\Models\PurchaseOrder;
use App\Models\ServiceOutage;
use App\Models\StockBatch;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WaterOutlet;
use App\Models\WorkOrder;
use App\Models\YardTrailer;
use App\Notifications\DueDateReminder;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The daily reminders for site operations: warranties, vehicles, post, cleaning, water checks, calibration, pest control, maintenance, work orders, PAT, docks, out-of-hours requests, and the security, logistics and IT and plant registers.
 * Used by the reminders:send command, whose constants and helpers they use.
 */
trait RemindsAboutSiteOperations
{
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
}
