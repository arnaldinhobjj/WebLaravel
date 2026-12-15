<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\User;
use App\Support\AccessGuard;
use App\Support\AccessLog;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

/**
 * Turning a person's account off when they leave, and back on. A
 * deactivated person can't sign in and their AI tokens and calendar link
 * stop working, but everything they did stays, under their name.
 */
class AccountStatusController extends Controller
{
    public function deactivate(User $person): RedirectResponse
    {
        if ($person->is(CurrentUser::get())) {
            throw ValidationException::withMessages(['account' => 'You can’t deactivate your own account. Ask someone else who can edit people.']);
        }
        if (! $person->isActive()) {
            return redirect()->route('people.edit', $person)->with('status', "{$person->name}’s account is already deactivated.");
        }

        AccessGuard::keepAManager(function () use ($person) {
            $person->deactivate();
            AccessLog::record('deactivated', $person);
        }, 'account');

        return redirect()->route('people.edit', $person)->with('status', trim("{$person->name}’s account is deactivated. They can no longer sign in. ".self::handover($person)));
    }

    public function reactivate(User $person): RedirectResponse
    {
        if ($person->isActive()) {
            return redirect()->route('people.edit', $person)->with('status', "{$person->name}’s account is already active.");
        }

        $person->reactivate();
        AccessLog::record('reactivated', $person);

        return redirect()->route('people.edit', $person)->with('status', "{$person->name}’s account is active again. They can sign in with their old password.");
    }

    /**
     * What still needs passing on: their open tickets and the people who report to them.
     */
    public static function handover(User $person): string
    {
        $openTickets = Ticket::active()->where('assignee_id', $person->id)->count();
        $reports = $person->reports()->active()->count();
        $parts = array_filter([
            $openTickets > 0 ? $openTickets.' open '.str('ticket')->plural($openTickets).' still assigned to them' : null,
            $reports > 0 ? $reports.' '.str('person')->plural($reports).' still '.($reports === 1 ? 'reports' : 'report').' to them' : null,
        ]);

        return $parts === [] ? '' : 'To hand over: '.implode(', and ', $parts).'.';
    }
}
