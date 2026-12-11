<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Signing in with email and password, and signing out.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /**
     * Failed sign-ins allowed from one IP address across every account, so
     * nobody can try a common password against many people. Generous, as a
     * whole site may share one address.
     */
    private const MAX_ATTEMPTS_PER_IP = 30;

    /** How long failed attempts from one IP address count, in seconds. */
    private const IP_DECAY_SECONDS = 600;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::lower($credentials['email']).'|'.$request->ip();
        $ipThrottleKey = 'login-ip|'.$request->ip();

        foreach ([$throttleKey => self::MAX_ATTEMPTS, $ipThrottleKey => self::MAX_ATTEMPTS_PER_IP] as $key => $maxAttempts) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                throw ValidationException::withMessages([
                    'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
                ]);
            }
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey);
            RateLimiter::hit($ipThrottleKey, self::IP_DECAY_SECONDS);

            throw ValidationException::withMessages(['email' => 'That email and password don’t match.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
