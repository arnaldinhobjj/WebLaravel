<?php

namespace App\Http\Controllers;

use App\Models\User;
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
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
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

        // Only checked once the password is right, so it doesn't tell strangers which accounts exist.
        $deactivated = false;
        $needsCode = null;
        $signedIn = Auth::attemptWhen($credentials, function (User $user) use (&$deactivated, &$needsCode): bool {
            $deactivated = ! $user->isActive();
            if (! $deactivated && $user->hasTwoFactor()) {
                $needsCode = $user;

                return false;
            }

            return ! $deactivated;
        }, $request->boolean('remember'));

        if ($deactivated) {
            throw ValidationException::withMessages(['email' => 'This account has been deactivated. Ask whoever looks after people in Fort Vale if you need it back.']);
        }

        // Right password, but the code from their authenticator app comes next.
        if ($needsCode !== null) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();
            $request->session()->put(TwoFactorChallengeController::SESSION_KEY, [
                'id' => $needsCode->getKey(),
                'remember' => $request->boolean('remember'),
                'expires' => now()->addMinutes(10)->getTimestamp(),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        if (! $signedIn) {
            RateLimiter::hit($throttleKey);
            RateLimiter::hit($ipThrottleKey, self::IP_DECAY_SECONDS);

            throw ValidationException::withMessages(['email' => 'That email and password don’t match.']);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        Auth::user()->forceFill(['last_login_at' => now()])->saveQuietly();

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
