<?php

namespace App\Services\Auth;

use GuzzleHttp\RequestOptions;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/**
 * Signing in with a Microsoft 365 work account, through one organisation's
 * own Entra ID tenant (services.microsoft.tenant), never "common", so only
 * that organisation's accounts are accepted.
 */
class MicrosoftProvider extends AbstractProvider implements ProviderInterface
{
    protected $scopeSeparator = ' ';

    protected $scopes = ['openid', 'profile', 'email', 'User.Read'];

    protected function tenant(): string
    {
        return rawurlencode((string) config('services.microsoft.tenant'));
    }

    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase("https://login.microsoftonline.com/{$this->tenant()}/oauth2/v2.0/authorize", $state);
    }

    protected function getTokenUrl(): string
    {
        return "https://login.microsoftonline.com/{$this->tenant()}/oauth2/v2.0/token";
    }

    /**
     * @return array<string, mixed>
     */
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get('https://graph.microsoft.com/v1.0/me', [
            RequestOptions::HEADERS => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token],
            RequestOptions::QUERY => ['$select' => 'id,displayName,mail,userPrincipalName'],
        ]);

        return json_decode((string) $response->getBody(), true);
    }

    /**
     * @param  array<string, mixed>  $user
     */
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            'id' => $user['id'] ?? null,
            'name' => $user['displayName'] ?? null,
            'email' => $user['mail'] ?? $user['userPrincipalName'] ?? null,
        ]);
    }
}
