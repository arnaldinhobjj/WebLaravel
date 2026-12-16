<?php

namespace App\Console\Commands\Reminders;

use App\Models\Ticket;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\TicketTargets;
use Illuminate\Database\Eloquent\Builder;

/**
 * The reminders for tickets: overdue tickets to their assignee (daily), and
 * response targets about to be missed or missed (every 15 minutes).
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

    /**
     * Warns once when three quarters of a target's time has gone, and once
     * when it is missed: the assignee, or the people who edit tickets when
     * nobody is assigned.
     */
    private function remindAboutTicketTargets(): int
    {
        // The longest default target is 120 hours, so a quarter of it is 30.
        $soon = now()->addHours(30);
        $tickets = Ticket::query()->active()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $reply) => $reply->whereNull('first_replied_at')->where('respond_by', '<=', $soon)->where('respond_by', '>=', now()->subDays(self::TICKET_OVERDUE_DAYS)))
                ->orWhere(fn (Builder $resolve) => $resolve->where('resolve_by', '<=', $soon)->where('resolve_by', '>=', now()->subDays(self::TICKET_OVERDUE_DAYS))))
            ->orderBy('id')
            ->get();
        if ($tickets->isEmpty()) {
            return 0;
        }

        $assignees = User::active()->whereKey($tickets->pluck('assignee_id')->filter()->unique()->all())->get()->keyBy('id');
        $editors = null;
        $sent = 0;

        foreach ($tickets as $ticket) {
            foreach (['respond' => TicketTargets::respondState($ticket), 'resolve' => TicketTargets::resolveState($ticket)] as $kind => $state) {
                if (! in_array($state, ['due_soon', 'overdue'], true)) {
                    continue;
                }

                $assignee = $ticket->assignee_id ? $assignees->get($ticket->assignee_id) : null;
                $recipients = $assignee !== null
                    ? collect([$assignee])
                    : ($editors ??= User::whoCan('tickets.edit'));
                $recipients = $recipients->filter(fn (User $person): bool => $person->can('tickets.view') && $ticket->isVisibleTo($person))->values();

                $due = $kind === 'respond' ? $ticket->respond_by : $ticket->resolve_by;
                $what = $kind === 'respond' ? 'first reply' : 'resolve';
                $sent += $this->sendOnce(
                    "ticket-target:{$ticket->id}:{$kind}:{$state}:{$due->timestamp}",
                    $recipients,
                    new DueDateReminder(
                        $state === 'overdue'
                            ? "Ticket #{$ticket->id} missed its {$what} target: {$ticket->subject}"
                            : "Ticket #{$ticket->id} {$what} due by {$due->format('H:i')}: {$ticket->subject}",
                        $ticket->priority->label().' priority, '.mb_strtolower($ticket->status->label()).($assignee === null ? ', nobody assigned.' : '.'),
                        route('tickets.show', $ticket, false),
                    ),
                );
            }
        }

        return $sent;
    }
}
