<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketFollower;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;

/**
 * Following a ticket: anyone who can see it may follow it to get its reply
 * and status emails, and find it under "Following" in the ticket list.
 */
class TicketFollowController extends Controller
{
    public function store(Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me), 404);

        TicketFollower::firstOrCreate(['ticket_id' => $ticket->id, 'user_id' => $me->id]);

        return back()->with('status', "You’re following #{$ticket->id}. You’ll get an email when someone replies or changes its status.");
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me), 404);

        $ticket->followers()->where('user_id', $me->id)->delete();

        return back()->with('status', "You stopped following #{$ticket->id}.");
    }
}
