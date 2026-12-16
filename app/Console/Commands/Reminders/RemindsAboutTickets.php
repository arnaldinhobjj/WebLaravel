<?php

namespace App\Console\Commands\Reminders;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\DueDateReminder;

/**
 * The daily reminders for tickets: overdue tickets, to their assignee.
 * Used by the reminders:send command, whose constants and helpers they use.
 */
trait RemindsAboutTickets
{
    /**
     * Tells the assignee once, the day after an active ticket's due date,
     * that it is overdue. Unassigned tickets show as overdue in the list.
     */
    private function remindAboutOverdueTickets(): int
    {
        $sent = 0;
        $tickets = Ticket::query()->active()->whereNotNull('assignee_id')
            ->whereDate('due_on', '>=', today()->subDays(self::TICKET_OVERDUE_DAYS))->whereDate('due_on', '<', today())
            ->orderBy('id')
            ->get();
        if ($tickets->isEmpty()) {
            return 0;
        }

        $assignees = User::active()->whereKey($tickets->pluck('assignee_id')->unique()->all())->get()->keyBy('id');

        foreach ($tickets as $ticket) {
            $assignee = $assignees->get($ticket->assignee_id);
            if ($assignee === null || ! $assignee->can('tickets.view')) {
                continue;
            }

            $sent += $this->sendOnce(
                "ticket-overdue:{$ticket->id}:{$ticket->due_on->toDateString()}",
                collect([$assignee]),
                new DueDateReminder(
                    "Ticket #{$ticket->id} overdue since {$ticket->due_on->format('j M')}: {$ticket->subject}",
                    $ticket->priority->label().' priority, '.mb_strtolower($ticket->status->label()).' · resolve it or set a new due date.',
                    route('tickets.show', $ticket, false),
                ),
            );
        }

        return $sent;
    }
}
