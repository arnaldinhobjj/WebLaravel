<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketTimeEntry;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Logging time spent on a ticket (for people who may edit tickets), and
 * removing your own entries.
 */
class TicketTimeEntryController extends Controller
{
    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me), 404);
        $data = $request->validate([
            'time' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $minutes = TicketTimeEntry::parseMinutes($data['time'])
            ?? throw ValidationException::withMessages(['time' => 'Enter the time like 45m, 1h 30m or 1:30 (up to a day).']);

        $ticket->timeEntries()->create(['user_id' => $me->id, 'minutes' => $minutes, 'note' => $data['note'] ?? null]);

        return redirect()->to(route('tickets.show', $ticket).'#time')->with('status', 'Logged '.TicketTimeEntry::format($minutes).'.');
    }

    public function destroy(Ticket $ticket, TicketTimeEntry $entry): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me) && $entry->ticket_id === $ticket->id && $entry->user_id === $me->id, 404);

        $entry->delete();

        return redirect()->to(route('tickets.show', $ticket).'#time')->with('status', 'Removed '.TicketTimeEntry::format($entry->minutes).'.');
    }
}
