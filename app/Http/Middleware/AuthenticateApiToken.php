<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The API's sign-in: `Authorization: Bearer fvp_…`. The request then acts as
 * the token's owner, who must still have an active account and be allowed
 * to use the API. Unknown, expired or revoked tokens get 401.
 */
class AuthenticateApiToken
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $token = ApiToken::findByPlain((string) $request->bearerToken());

        if ($token === null || $token->hasExpired() || $token->user === null || ! $token->user->isActive() || ! $token->user->hasPermission('api.connect')) {
            return response()->json(['message' => 'A valid Fort Vale API token is needed. Make one under Settings → API tokens.'], 401)
                ->header('WWW-Authenticate', 'Bearer realm="Fort Vale"');
        }

        Auth::setUser($token->user);
        $request->attributes->set('api_token_id', $token->id);
        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
