<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccessLog;
use App\Support\AccountAlerts;
use App\Support\CurrentUser;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Turning two-step sign-in on and off in Settings, and an admin turning it
 * off for someone who lost their phone.
 */
class TwoFactorController extends Controller
{
    /** The secret being set up, kept in the session until a code confirms it. */
    public const SETUP_KEY = 'two_factor.setup_secret';

    public function start(Request $request, User $user): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);

        if ($user->hasTwoFactor()) {
            return redirect()->route('settings.edit', $user)->with('status', 'Two-step sign-in is already on.');
        }

        $request->session()->put(self::SETUP_KEY, Totp::newSecret());

        return redirect()->to(route('settings.edit', $user).'#two-factor-title');
    }

    public function confirm(Request $request, User $user): RedirectResponse
    {
        $secret = $request->session()->get(self::SETUP_KEY);
        if (! is_string($secret)) {
            return redirect()->route('settings.edit', $user);
        }

        $data = $request->validateWithBag('twoFactor', ['code' => ['required', 'string', 'max:20']]);
        $step = Totp::verify($secret, $data['code']);
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'That code isn’t right. Check the time on your phone, and enter the newest code.'])
                ->errorBag('twoFactor')->redirectTo(route('settings.edit', $user).'#two-factor-title');
        }

        $codes = $user->enableTwoFactor($secret, $step);
        $request->session()->forget(self::SETUP_KEY);

        return redirect()->to(route('settings.edit', $user).'#two-factor-title')
            ->with('status', 'Two-step sign-in is on.')
            ->with('recovery_codes', $codes);
    }

    public function regenerateRecoveryCodes(Request $request, User $user): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);
        abort_unless($user->hasTwoFactor(), 404);

        return redirect()->to(route('settings.edit', $user).'#two-factor-title')
            ->with('status', 'New recovery codes made. The old ones no longer work.')
            ->with('recovery_codes', $user->regenerateRecoveryCodes());
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $request->validateWithBag('twoFactor', ['current_password' => ['required', 'current_password']]);

        $user->disableTwoFactor();
        $request->session()->forget(self::SETUP_KEY);

        return redirect()->route('settings.edit', $user)->with('status', 'Two-step sign-in is off.');
    }

    /**
     * For someone who lost their phone and their recovery codes: they sign in
     * with their password alone and can set it up again.
     */
    public function reset(User $person, AccountAlerts $alerts): RedirectResponse
    {
        $me = CurrentUser::get();
        if (! AccountAlerts::mayChangeSignIn($me, $person)) {
            return redirect()->route('people.edit', $person)->withErrors(['account' => AccountAlerts::REFUSED]);
        }

        if ($person->hasTwoFactor()) {
            $person->disableTwoFactor();
            AccessLog::record('reset 2FA for', $person);
            $alerts->send($person, 'turned off two-step sign-in for your account', $me);
        }

        return redirect()->route('people.edit', $person)->with('status', "Two-step sign-in is off for {$person->name}. They can sign in with their password and turn it on again in Settings.");
    }
}
