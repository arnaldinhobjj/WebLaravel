<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Where you're signed in (Settings), and signing out everywhere else.
 */
class SignedInDeviceController extends Controller
{
    /**
     * Your other browsers and devices, newest first. Only known when sessions
     * are kept in the database; empty otherwise.
     *
     * @return Collection<int, array{device: string, ip: ?string, last_active: Carbon, is_current: bool}>
     */
    public static function devicesFor(User $user, Request $request): Collection
    {
        if (config('session.driver') !== 'database') {
            return collect();
        }

        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'device' => self::describe((string) $session->user_agent),
                'ip' => $session->ip_address,
                'last_active' => Carbon::createFromTimestamp((int) $session->last_activity),
                'is_current' => hash_equals((string) $session->id, $request->session()->getId()),
            ]);
    }

    /**
     * "Chrome on Windows" from a browser's user agent.
     */
    public static function describe(string $userAgent): string
    {
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => null,
        };
        $system = match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X') => 'Mac',
            str_contains($userAgent, 'CrOS') => 'Chromebook',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser !== null && $system !== null => "{$browser} on {$system}",
            $browser !== null || $system !== null => (string) ($browser ?? $system),
            default => 'Unknown device',
        };
    }

    public function destroyOthers(Request $request, User $user): RedirectResponse
    {
        $data = $request->validateWithBag('devices', ['current_password' => ['required', 'current_password']]);

        // Other sessions end on their next click (auth.session), remember-me cookies included.
        Auth::logoutOtherDevices($data['current_password']);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return redirect()->to(route('settings.edit', $user).'#devices-title')->with('status', 'Signed out on every other browser and device.');
    }
}
