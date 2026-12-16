<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Contracts\PasskeyDeletedResponse as PasskeyDeletedResponseContract;

/**
 * After removing a passkey from Settings.
 */
class PasskeyDeletedResponse implements PasskeyDeletedResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['status' => 'passkey-deleted'], 200);
        }

        return redirect()->to(route('settings.edit', $request->user()).'#passkeys-title')->with('status', 'Passkey removed.');
    }
}
