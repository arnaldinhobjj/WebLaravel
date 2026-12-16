<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\User;
use App\Support\BellAreas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request, User $user): View
    {
        return view('settings.edit', [
            'user' => $user,
            'devices' => SignedInDeviceController::devicesFor($user, $request),
            'passkeys' => $user->passkeys()->latest()->get(),
            'passwordConfirmed' => ConfirmPasswordController::isRecent($request),
        ]);
    }

    public function update(UpdateSettingsRequest $request, User $user): RedirectResponse
    {
        $data = $request->safe()->except(['email_preferences', 'bell_areas']);

        if ($request->has('bell_areas')) {
            $data['bell_areas'] = array_intersect_key($request->validated('bell_areas', []), BellAreas::all());
        }

        // Unticked boxes aren't sent, so the form marks that the email choices were on it.
        if ($request->boolean('email_preferences_shown')) {
            $chosen = $request->validated('email_preferences', []);
            $data['email_preferences'] = collect(User::EMAIL_PREFERENCES)->map(fn (string $label, string $event): bool => in_array($event, $chosen, true))->all();
        }

        $user->update($data);

        return redirect()
            ->route('settings.edit', $user)
            ->with('status', 'Settings saved.');
    }

    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $data = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ], ['password.different' => 'Choose a new password that’s different from your current one.']);

        $user->update(['password' => $data['password']]);

        return redirect()->route('settings.edit', $user)->with('status', 'Password changed.');
    }
}
