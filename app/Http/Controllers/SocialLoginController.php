<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * "Sign in with Microsoft" and "Sign in with Google". Only for people who
 * already have a Fort Vale account with the same email: nobody is added this way.
 */
class SocialLoginController extends Controller
{
    /** Button labels, by provider. */
    public const PROVIDERS = ['microsoft' => 'Microsoft', 'google' => 'Google'];

    /**
     * The providers set up in config/services.php, for the sign-in page.
     *
     * @return array<string, string>
     */
    public static function configuredProviders(): array
    {
        return array_filter(self::PROVIDERS, fn (string $label, string $provider): bool => self::isConfigured($provider), ARRAY_FILTER_USE_BOTH);
    }

    public static function isConfigured(string $provider): bool
    {
        if (! isset(self::PROVIDERS[$provider]) || blank(config("services.{$provider}.client_id")) || blank(config("services.{$provider}.client_secret"))) {
            return false;
        }

        // A shared tenant (or the personal accounts tenant, by name or id) would let
        // any Microsoft account in, with an email it chose itself.
        return $provider !== 'microsoft'
            || ! in_array(strtolower((string) config('services.microsoft.tenant')), ['', 'common', 'organizations', 'consumers', '9188040d-6c67-4c5b-b112-36a304b66dad'], true);
    }

    public function redirect(string $provider): SymfonyRedirect
    {
        abort_unless(self::isConfigured($provider), 404);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(self::isConfigured($provider), 404);

        try {
            $account = Socialite::driver($provider)->user();
        } catch (Throwable $exception) {
            Log::info("{$provider} sign-in failed: {$exception->getMessage()}");

            return $this->refuse(self::PROVIDERS[$provider].' sign-in didn’t finish. Try again.');
        }

        $email = mb_strtolower(trim((string) $account->getEmail()));
        if ($email === '' || ! $this->isTrusted($provider, $account->getRaw())) {
            return $this->refuse('That '.self::PROVIDERS[$provider].' account can’t be used to sign in here.');
        }

        $user = User::where('email', $email)->first();
        if ($user === null) {
            return $this->refuse("No Fort Vale account uses {$email}. Ask whoever looks after people in Fort Vale to add you.");
        }
        if (! $user->isActive()) {
            return $this->refuse('This account has been deactivated. Ask whoever looks after people in Fort Vale if you need it back.');
        }

        if ($user->hasTwoFactor()) {
            return TwoFactorChallengeController::startFor($request, $user, false);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Google must have checked the email, and it must be the organisation's
     * Workspace domain when one is set. Microsoft is limited by its tenant.
     *
     * @param  array<string, mixed>  $raw
     */
    private function isTrusted(string $provider, array $raw): bool
    {
        if ($provider !== 'google') {
            return true;
        }

        $domain = config('services.google.domain');

        return filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && (blank($domain) || strcasecmp((string) ($raw['hd'] ?? ''), (string) $domain) === 0);
    }

    private function refuse(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
