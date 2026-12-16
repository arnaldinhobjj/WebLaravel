<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketLink;
use App\Support\CurrentUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Linking a ticket to a related one, and taking the link away. Needs the
 * permission to edit tickets and to see both tickets; the link shows on both.
 */
class TicketLinkController extends Controller
{
    /** The most tickets one ticket can be linked to. */
    public const MAX_LINKS = 20;

    public function store(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me), 404);
        $data = $request->validate(['related' => ['required', 'string', 'max:20']]);

        $number = ltrim(trim($data['related']), '#');
        $other = ctype_digit($number) ? Ticket::find((int) $number) : null;

        $problem = match (true) {
            $other === null || ! $other->isVisibleTo($me) => "There's no ticket #{$number} you can see.",
            $other->is($ticket) => 'A ticket can’t be related to itself.',
            $ticket->isRelatedTo($other) => "This ticket is already linked to #{$other->id}.",
            self::linkCount($ticket) >= self::MAX_LINKS => 'This ticket already has '.self::MAX_LINKS.' related tickets, the most it can have.',
            self::linkCount($other) >= self::MAX_LINKS => "#{$other->id} already has ".self::MAX_LINKS.' related tickets, the most it can have.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['related' => $problem]);
        }

        [$low, $high] = TicketLink::pair($ticket, $other);
        try {
            $ticket->getConnection()->transaction(function () use ($ticket, $other, $low, $high, $me) {
                TicketLink::create(['ticket_id' => $low, 'related_id' => $high, 'user_id' => $me->id]);
                $ticket->activities()->create(['type' => 'linked', 'user_id' => $me->id, 'to_label' => '#'.$other->id]);
                $other->activities()->create(['type' => 'linked', 'user_id' => $me->id, 'to_label' => '#'.$ticket->id]);
            });
        } catch (UniqueConstraintViolationException) {
            // Someone linked the same two tickets a moment ago.
        }

        return back()->with('status', "Linked to #{$other->id}.");
    }

    public function destroy(Ticket $ticket, Ticket $related): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($ticket->isVisibleTo($me) && $related->isVisibleTo($me), 404);

        [$low, $high] = TicketLink::pair($ticket, $related);
        $removed = $ticket->getConnection()->transaction(function () use ($ticket, $related, $low, $high, $me): bool {
            if (TicketLink::where('ticket_id', $low)->where('related_id', $high)->delete() === 0) {
                return false;
            }
            $ticket->activities()->create(['type' => 'unlinked', 'user_id' => $me->id, 'from_label' => '#'.$related->id]);
            $related->activities()->create(['type' => 'unlinked', 'user_id' => $me->id, 'from_label' => '#'.$ticket->id]);

            return true;
        });

        return back()->with('status', $removed ? "Removed the link to #{$related->id}." : 'Those tickets weren’t linked.');
    }

    /** Every link a ticket has, whoever can see the other ticket. */
    private static function linkCount(Ticket $ticket): int
    {
        return TicketLink::where('ticket_id', $ticket->id)->orWhere('related_id', $ticket->id)->count();
    }
}
