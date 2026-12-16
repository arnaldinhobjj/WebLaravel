<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSettingsRequest;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\AccessLog;
use App\Support\BellAreas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
            'colleagues' => User::active()->whereKeyNot($user->id)->orderBy('name')->get(['id', 'name']),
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

    /**
     * Out of office: between two dates a deputy decides this person's
     * approvals. The deputy hears about it in their bell, and the change is
     * kept with other access changes.
     */
    public function updateAway(Request $request, User $user): RedirectResponse
    {
        if ($request->boolean('clear')) {
            if ($user->deputy_id !== null) {
                $user->forceFill(['away_from' => null, 'away_until' => null, 'deputy_id' => null])->save();
                AccessLog::record('cleared deputy', $user);
            }

            return redirect()->route('settings.edit', $user)->with('status', 'You’re no longer marked as away.');
        }

        $data = $request->validateWithBag('away', [
            'away_from' => ['required', 'date', 'after_or_equal:today'],
            'away_until' => ['required', 'date', 'after_or_equal:away_from', 'before_or_equal:'.today()->addDays(90)->toDateString()],
            'deputy_id' => ['required', 'integer', Rule::exists('users', 'id')->whereNull('deactivated_at')->whereNot('id', $user->id)],
        ], [
            'away_until.before_or_equal' => 'Out of office can be set for up to 90 days at a time.',
            'deputy_id.exists' => 'Choose someone else with an active account.',
        ]);

        $user->forceFill($data)->save();
        $deputy = User::findOrFail($data['deputy_id']);
        $dates = $user->away_from->format('j M').' to '.$user->away_until->format('j M Y');
        AccessLog::record('set deputy', $user, ["Deputy: {$deputy->name}, {$dates}"]);
        $deputy->notify(new DueDateReminder("{$user->name} handed you their approvals", "While they’re away, {$dates}.", route('approvals.index', [], false)));

        return redirect()->route('settings.edit', $user)->with('status', "{$deputy->name} will decide your approvals from {$dates}.");
    }
}
