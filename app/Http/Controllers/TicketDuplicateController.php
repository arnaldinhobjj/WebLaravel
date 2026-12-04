<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Closing a ticket as a duplicate of another, and undoing it. Needs the
 * permission to edit tickets and to see both tickets.
 */
class TicketDuplicateController extends Controller
{
    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me), 404);
        $data = $request->validate(['original' => ['required', 'string', 'max:20']]);

        $number = ltrim(trim($data['original']), '#');
        $original = ctype_digit($number) ? Ticket::find((int) $number) : null;

        $problem = match (true) {
            $original === null || ! $original->isVisibleTo($me) => "There's no ticket #{$number} you can see.",
            $original->is($ticket) => 'A ticket can’t be a duplicate of itself.',
            $original->duplicate_of_id !== null => "#{$original->id} is itself a duplicate of #{$original->duplicate_of_id}. Use #{$original->duplicate_of_id} instead.",
            $ticket->duplicate_of_id !== null => "This ticket is already a duplicate of #{$ticket->duplicate_of_id}.",
            $ticket->duplicates()->exists() => 'Other tickets are duplicates of this one, so it can’t become a duplicate itself.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['original' => $problem]);
        }

        $ticket->markAsDuplicateOf($original, $me);

        return back()->with('status', "Closed as a duplicate of #{$original->id}.");
    }

    public function destroy(Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me), 404);

        $ticket->unmarkAsDuplicate($me);

        return back()->with('status', 'No longer a duplicate. The ticket is open again.');
    }
}
