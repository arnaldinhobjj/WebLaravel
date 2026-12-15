<?php

namespace App\Console\Commands;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tickets:housekeeping')]
#[Description('Closes tickets that have stayed resolved for a while, and reopens waiting tickets whose date has come')]
class TicketHousekeeping extends Command
{
    public function handle(): int
    {
        $reopened = $this->reopenWaitingTickets();
        $closed = $this->closeResolvedTickets();

        $this->info("Reopened {$reopened} waiting ".str('ticket')->plural($reopened).", closed {$closed} resolved ".str('ticket')->plural($closed).'.');

        return self::SUCCESS;
    }

    /**
     * Waiting tickets whose "waiting until" day has come go back to Open, and
     * their assignee gets a note in the bell.
     */
    private function reopenWaitingTickets(): int
    {
        $count = 0;
        $due = Ticket::where('status', TicketStatus::Waiting->value)
            ->whereNotNull('waiting_until')
            ->whereDate('waiting_until', '<=', today())
            ->orderBy('id')
            ->get();

        foreach ($due as $ticket) {
            if (! $ticket->changeStatusAutomatically(TicketStatus::Waiting, TicketStatus::Open, 'wait_over')) {
                continue;
            }
            $count++;

            $assignee = $ticket->assignee_id ? User::active()->find($ticket->assignee_id) : null;
            if ($assignee !== null && $assignee->can('tickets.view')) {
                $assignee->notify(new DueDateReminder(
                    "Ticket #{$ticket->id} is open again: {$ticket->subject}",
                    'It was waiting until '.$ticket->waiting_until->format('j M').'. Pick it back up.',
                    route('tickets.show', $ticket, false),
                ));
            }
        }

        return $count;
    }

    /**
     * Tickets resolved more than the configured number of days ago close
     * (0 days turns this off). A reply from the requester reopens a resolved
     * ticket, so these are the ones nobody came back to.
     */
    private function closeResolvedTickets(): int
    {
        $days = (int) config('fortvale.tickets.auto_close_days');
        if ($days <= 0) {
            return 0;
        }

        $count = 0;
        $due = Ticket::where('status', TicketStatus::Resolved->value)
            ->where('resolved_at', '<=', now()->subDays($days))
            ->orderBy('id')
            ->get();

        foreach ($due as $ticket) {
            $count += (int) $ticket->changeStatusAutomatically(TicketStatus::Resolved, TicketStatus::Closed, 'auto_closed');
        }

        return $count;
    }
}
