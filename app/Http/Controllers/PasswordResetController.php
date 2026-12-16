<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Email\Mailer;
use App\Support\AppUrl;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "Forgot your password?": an emailed link, valid for an hour, to choose a new one.
 */
class PasswordResetController extends Controller
{
    /** Shown whether or not the address has an account, so it doesn't tell strangers who works here. */
    public const SENT = 'If that email has a Fort Vale account, we’ve sent it a link to choose a new password. The link works for an hour.';

    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request, Mailer $mailer): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        Password::sendResetLink($data, function (User $user, string $token) use ($mailer): void {
            if (! $user->isActive()) {
                return;
            }

            $link = AppUrl::route('password.reset', ['token' => $token, 'email' => $user->email]);
            $mailer->send(
                [$user->email => $user->name],
                'Choose a new Fort Vale password',
                "Hi {$user->name},\n\nSomeone (hopefully you) asked to reset your Fort Vale password. Use the link below to choose a new one. It works for an hour.\n\nIf you didn’t ask, you can ignore this email: your password stays the same.",
                [],
                'reset',
                null,
                $link,
            );
        });

        return back()->with('status', self::SENT);
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $changed = false;
        $status = Password::reset($data, function (User $user, string $password) use (&$changed): void {
            if (! $user->isActive()) {
                return;
            }

            $changed = true;
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET || ! $changed) {
            throw ValidationException::withMessages(['email' => 'This link has expired or was already used. Ask for a new one.']);
        }

        return redirect()->route('login')->with('status', 'Password changed. Sign in with your new password.');
    }
}
