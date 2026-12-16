<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The second step of signing in for people with two-step sign-in on: the
 * code from their authenticator app, or one of their recovery codes.
 */
class TwoFactorChallengeController extends Controller
{
    /** Where the login page leaves who got their password right. */
    public const SESSION_KEY = 'login.two_factor';

    private const MAX_ATTEMPTS = 5;

    /**
     * After the password (or Microsoft or Google) checked out: asks for the
     * code, which the person has ten minutes to enter.
     */
    public static function startFor(Request $request, User $user, bool $remember): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, [
            'id' => $user->getKey(),
            'remember' => $remember,
            'expires' => now()->addMinutes(10)->getTimestamp(),
        ]);

        return redirect()->route('two-factor.challenge');
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Sign in again.']);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ], ['code.required_without' => 'Enter the code from your authenticator app.']);

        $throttleKey = 'two-factor|'.$user->getKey();
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $request->session()->forget(self::SESSION_KEY);

            throw ValidationException::withMessages(['email' => 'Too many wrong codes. Sign in again in '.RateLimiter::availableIn($throttleKey).' seconds.'])->redirectTo(route('login'));
        }

        $field = filled($data['recovery_code'] ?? null) ? 'recovery_code' : 'code';
        $passed = $field === 'recovery_code'
            ? $user->useRecoveryCode($data['recovery_code'])
            : $this->useAppCode($user, (string) $data['code']);

        if (! $passed) {
            RateLimiter::hit($throttleKey, 300);

            throw ValidationException::withMessages([$field => $field === 'code' ? 'That code isn’t right. Check your app and try again.' : 'That recovery code isn’t right, or it has been used.']);
        }

        RateLimiter::clear($throttleKey);
        $remember = (bool) $request->session()->pull(self::SESSION_KEY)['remember'];
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        $left = count($user->two_factor_recovery_codes ?? []);
        $redirect = redirect()->intended(route('dashboard'));

        return $field === 'recovery_code'
            ? $redirect->with('status', "Signed in with a recovery code. You have {$left} left; you can make new ones in Settings.")
            : $redirect;
    }

    /**
     * Who got their password right in the last ten minutes, if they still may sign in.
     */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! is_array($pending) || ($pending['expires'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        $user = User::find($pending['id'] ?? null);

        return $user !== null && $user->isActive() && $user->hasTwoFactor() ? $user : null;
    }

    /**
     * Checks an app code and marks its time step used, so it can't be used again.
     */
    private function useAppCode(User $user, string $code): bool
    {
        $step = Totp::verify($user->two_factor_secret, $code, $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }

        return User::whereKey($user->getKey())
            ->where(fn ($query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]) === 1;
    }
}
