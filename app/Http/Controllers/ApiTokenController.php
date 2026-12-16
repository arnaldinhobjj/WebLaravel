<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings → API tokens: making and revoking my personal access tokens,
 * and what the API offers.
 */
class ApiTokenController extends Controller
{
    /** The most tokens one person may hold. */
    public const MAX_TOKENS = 10;

    public function index(): View
    {
        return view('settings.api-tokens', [
            'tokens' => ApiToken::where('user_id', CurrentUser::get()->id)->latest('id')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'lifetime' => ['required', Rule::in(array_keys(ApiToken::LIFETIMES))],
        ]);
        if (ApiToken::where('user_id', $me->id)->count() >= self::MAX_TOKENS) {
            return back()->withErrors(['name' => 'You have '.self::MAX_TOKENS.' tokens already. Revoke one you no longer use first.']);
        }
        ['plain' => $plain] = ApiToken::issue($me, trim($data['name']), $data['lifetime'] === 'never' ? null : (int) $data['lifetime']);

        return redirect()->route('api-tokens.index')->with('new_api_token', $plain);
    }

    public function destroy(ApiToken $token): RedirectResponse
    {
        abort_unless($token->user_id === CurrentUser::get()->id, 404);
        $token->delete();

        return redirect()->route('api-tokens.index')->with('status', "Token “{$token->name}” revoked. Anything using it stops working now.");
    }
}
