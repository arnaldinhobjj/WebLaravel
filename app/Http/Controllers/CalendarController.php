<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\LeaveRequest;
use App\Models\MaintenanceTask;
use App\Models\RoomBooking;
use App\Models\Shift;
use App\Models\Shipment;
use App\Models\Ticket;
use App\Models\TrainingRecord;
use App\Models\Visitor;
use App\Models\WorkOrder;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Throwable;

/**
 * A month at a glance: open tickets due that day, visitors expected and your
 * own shifts. Each kind only shows for people allowed to see it.
 */
class CalendarController extends Controller
{
    /** The most entries a day lists before "+ n more". */
    public const PER_DAY = 4;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $month = $this->month((string) $request->string('month'));
        $gridStart = $month->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)->startOfDay();

        /** @var array<string, list<array{kind: string, label: string, detail: string|null, url: string, sort: string}>> $entries */
        $entries = [];
        $add = function (Carbon $day, array $entry) use (&$entries): void {
            $entries[$day->toDateString()][] = $entry;
        };

        if ($me->can('tickets.view')) {
            Ticket::active()->visibleTo($me)
                ->whereNotNull('due_on')->whereBetween('due_on', [$gridStart, $gridEnd])
                ->get(['id', 'subject', 'due_on', 'priority', 'status'])
                ->each(fn (Ticket $ticket) => $add($ticket->due_on, [
                    'kind' => 'ticket', 'label' => "#{$ticket->id} {$ticket->subject}", 'detail' => null,
                    'url' => route('tickets.show', $ticket), 'sort' => '2',
                ]));
        }

        if ($me->can('visitors.view')) {
            Visitor::where(fn ($query) => $query
                ->whereBetween('expected_at', [$gridStart, $gridEnd->copy()->endOfDay()])
                ->orWhereBetween('arrived_at', [$gridStart, $gridEnd->copy()->endOfDay()]))
                ->get()
                ->each(function (Visitor $visitor) use ($add): void {
                    $when = $visitor->arrived_at ?? $visitor->expected_at;
                    $add($when, [
                        'kind' => 'visitor', 'label' => $visitor->name, 'detail' => $when->format('H:i'),
                        'url' => route('visitors.index', ['view' => 'all', 'q' => $visitor->name]), 'sort' => '1'.$when->format('Hi'),
                    ]);
                });
        }

        if ($me->can('shifts.view')) {
            Shift::where('user_id', $me->id)
                ->where('starts_at', '>=', $gridStart)->where('starts_at', '<', $gridEnd->copy()->addDay())
                ->get()
                ->each(fn (Shift $shift) => $add($shift->starts_at, [
                    'kind' => 'shift', 'label' => $shift->position ? "Shift · {$shift->position}" : 'Shift', 'detail' => $shift->timeRange(),
                    'url' => route('shifts.index', ['week' => $shift->starts_at->copy()->startOfWeek()->toDateString()]), 'sort' => '0'.$shift->starts_at->format('Hi'),
                ]));
        }

        if ($me->can('maintenance.view')) {
            MaintenanceTask::where('assignee_id', $me->id)
                ->whereBetween('next_due_on', [$gridStart, $gridEnd])
                ->get()
                ->each(fn (MaintenanceTask $task) => $add($task->next_due_on, [
                    'kind' => 'maintenance', 'label' => $task->name, 'detail' => null,
                    'url' => route('maintenance.show', $task), 'sort' => '2',
                ]));
        }

        if ($me->can('work_orders.view')) {
            WorkOrder::active()->where('assignee_id', $me->id)
                ->whereNotNull('due_on')->whereBetween('due_on', [$gridStart, $gridEnd])
                ->get(['id', 'title', 'due_on'])
                ->each(fn (WorkOrder $order) => $add($order->due_on, [
                    'kind' => 'workorder', 'label' => "#{$order->id} {$order->title}", 'detail' => null,
                    'url' => route('work-orders.show', $order), 'sort' => '2',
                ]));
        }

        if ($me->can('shipments.view')) {
            Shipment::where(fn ($query) => $query
                ->where(fn ($coming) => $coming->open()->whereBetween('expected_on', [$gridStart, $gridEnd]))
                ->orWhere(fn ($arrived) => $arrived->where('status', 'arrived')->whereBetween('arrived_at', [$gridStart, $gridEnd->copy()->endOfDay()])))
                ->get(['id', 'title', 'direction', 'status', 'expected_on', 'arrived_at'])
                ->each(fn (Shipment $shipment) => $add($shipment->arrived_at ?? $shipment->expected_on, [
                    'kind' => 'shipment', 'label' => ($shipment->isInbound() ? 'In: ' : 'Out: ').$shipment->title,
                    'detail' => $shipment->arrived_at ? $shipment->statusLabel() : null,
                    'url' => route('shipments.index', ['tab' => 'all', 'q' => "#{$shipment->id}"]), 'sort' => '2',
                ]));
        }

        if ($me->can('contracts.view')) {
            Contract::with('supplier:id,name')->get()->reject(fn (Contract $contract): bool => $contract->hasEnded())->each(function (Contract $contract) use ($add, $gridStart, $gridEnd): void {
                $noticeBy = $contract->noticeBy();
                if ($noticeBy !== null && $noticeBy->between($gridStart, $gridEnd) && $contract->notice_days > 0) {
                    $add($noticeBy, ['kind' => 'contract', 'label' => "Notice by: {$contract->title}", 'detail' => $contract->supplier->name, 'url' => route('contracts.show', $contract), 'sort' => '2']);
                }
                $end = $contract->currentEnd();
                if ($end !== null && $end->between($gridStart, $gridEnd)) {
                    $add($end, ['kind' => 'contract', 'label' => ($contract->auto_renews ? 'Renews: ' : 'Ends: ').$contract->title, 'detail' => $contract->supplier->name, 'url' => route('contracts.show', $contract), 'sort' => '2']);
                }
            });
        }

        if ($me->can('rooms.view')) {
            RoomBooking::where('user_id', $me->id)->overlapping($gridStart, $gridEnd->copy()->addDay())->with('room:id,name')->get()
                ->each(fn (RoomBooking $booking) => $add($booking->starts_at, [
                    'kind' => 'room', 'label' => "{$booking->starts_at->format('H:i')} {$booking->title}", 'detail' => $booking->room->name,
                    'url' => route('rooms.index', ['date' => $booking->starts_at->toDateString()]), 'sort' => '1'.$booking->starts_at->format('Hi'),
                ]));
        }

        if ($me->can('leave.view')) {
            $approves = $me->can('leave.approve');
            LeaveRequest::approvedBetween($gridStart, $gridEnd)->when(! $approves, fn ($query) => $query->where('user_id', $me->id))->with('user:id,name')->get()
                ->each(function (LeaveRequest $leave) use ($add, $gridStart, $gridEnd, $me): void {
                    $mine = $leave->user_id === $me->id;
                    for ($day = $leave->starts_on->copy()->max($gridStart)->copy(); $day->lte($leave->ends_on) && $day->lte($gridEnd); $day->addDay()) {
                        if (! $day->isWeekend()) {
                            $add($day->copy(), ['kind' => 'leave', 'label' => $mine ? 'On leave' : "Away: {$leave->user->name}", 'detail' => null, 'url' => route('leave.index', ['tab' => $mine ? 'mine' : 'away']), 'sort' => $mine ? '0' : '4']);
                        }
                    }
                });
        }

        if ($me->can('training.view')) {
            TrainingController::latestRecords([$me->id])
                ->filter(fn (TrainingRecord $record): bool => $record->expires_on !== null && $record->expires_on->between($gridStart, $gridEnd))
                ->each(fn (TrainingRecord $record) => $add($record->expires_on, [
                    'kind' => 'training', 'label' => "{$record->course->name} runs out", 'detail' => null,
                    'url' => route('directory.show', $me).'#training', 'sort' => '3',
                ]));
        }

        foreach ($entries as $date => $list) {
            usort($list, fn (array $a, array $b): int => strcmp($a['sort'].' '.$a['label'], $b['sort'].' '.$b['label']));
            $entries[$date] = $list;
        }

        $weeks = [];
        for ($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay()) {
            $weeks[intdiv($gridStart->diffInDays($day), 7)][] = $day->copy();
        }

        return view('calendar.index', [
            'month' => $month,
            'weeks' => $weeks,
            'entries' => $entries,
            'kinds' => array_filter([
                'shift' => $me->can('shifts.view') ? 'My shifts' : null,
                'visitor' => $me->can('visitors.view') ? 'Visitors' : null,
                'ticket' => $me->can('tickets.view') ? 'Tickets due' : null,
                'maintenance' => $me->can('maintenance.view') ? 'My maintenance' : null,
                'workorder' => $me->can('work_orders.view') ? 'My work orders' : null,
                'shipment' => $me->can('shipments.view') ? 'Shipments' : null,
                'contract' => $me->can('contracts.view') ? 'Contract notice and end dates' : null,
                'training' => $me->can('training.view') ? 'My training running out' : null,
                'room' => $me->can('rooms.view') ? 'My room bookings' : null,
                'leave' => $me->can('leave.view') ? ($me->can('leave.approve') ? 'Leave' : 'My leave') : null,
            ]),
        ]);
    }

    /**
     * The first day of the asked month ("2026-12"), or of this month.
     */
    private function month(string $month): Carbon
    {
        try {
            $first = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? Carbon::createFromFormat('!Y-m', $month) : null;
        } catch (Throwable) {
            $first = null;
        }

        return ($first ?: today())->startOfMonth();
    }
}
