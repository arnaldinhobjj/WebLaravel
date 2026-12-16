<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccessLog;
use App\Support\CurrentUser;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * A new person choosing their first password from an emailed invite, and
 * sending the invite again.
 */
class InvitationController extends Controller
{
    public function edit(Request $request, string $token): View
    {
        return view('auth.accept-invite', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $accepted = null;
        $status = Password::broker(Invitations::BROKER)->reset($data, function (User $user, string $password) use (&$accepted): void {
            if (! $user->isActive() || $user->last_login_at !== null) {
                return;
            }

            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'email_verified_at' => now()])->save();
            $accepted = $user;
        });

        if ($status !== Password::PASSWORD_RESET || $accepted === null) {
            throw ValidationException::withMessages(['email' => 'This invite has expired or was already used. Ask whoever added you to send a new one.']);
        }

        if ($accepted->hasTwoFactor()) {
            return TwoFactorChallengeController::startFor($request, $accepted, false);
        }

        Auth::login($accepted);
        $request->session()->regenerate();
        $accepted->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->route('dashboard')->with('status', 'Welcome to Fort Vale. Your password is set.');
    }

    /**
     * Sends a new invite to someone who hasn't signed in yet.
     */
    public function resend(User $person, Invitations $invitations): RedirectResponse
    {
        if (! $person->isActive() || $person->last_login_at !== null) {
            return redirect()->route('people.edit', $person)->with('status', "{$person->name} has already signed in, so there’s no invite to send.");
        }

        if (! $invitations->send($person, CurrentUser::get())) {
            return redirect()->route('people.edit', $person)->with('status', 'The invite email couldn’t be sent. Try again later.');
        }
        AccessLog::record('sent an invite to', $person);

        return redirect()->route('people.edit', $person)->with('status', "Invite sent to {$person->email}. It works for a week.");
    }
}
