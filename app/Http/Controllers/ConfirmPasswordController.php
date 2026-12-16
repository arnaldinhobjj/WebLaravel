<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Confirm your password" before something sensitive, such as adding a
 * passkey. Lasts auth.password_timeout seconds (three hours).
 */
class ConfirmPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.confirm-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']], ['password.current_password' => 'That password isn’t right.']);

        $request->session()->passwordConfirmed();

        return redirect()->intended(route('settings.edit', $request->user()).'#passkeys-title');
    }

    /**
     * Whether the password was confirmed recently enough to skip asking again.
     */
    public static function isRecent(Request $request): bool
    {
        return now()->getTimestamp() - (int) $request->session()->get('auth.password_confirmed_at', 0) < (int) config('auth.password_timeout', 10800);
    }
}
