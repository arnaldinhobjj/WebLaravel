<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Auth;
use Laravel\Passkeys\Http\Responses\PasskeyLoginResponse as BaseResponse;

/**
 * After signing in with a passkey: notes the sign-in time, as a password sign-in does.
 */
class PasskeyLoginResponse extends BaseResponse
{
    public function toResponse($request)
    {
        Auth::user()?->forceFill(['last_login_at' => now()])->saveQuietly();

        return parent::toResponse($request);
    }
}
