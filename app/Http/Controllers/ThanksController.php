<?php

namespace App\Http\Controllers;

use App\Models\Thanks;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Thanks: thank a colleague publicly. The newest come first, with this
 * month's most thanked alongside.
 */
class ThanksController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();

        return view('thanks.index', [
            'thanks' => Thanks::with(['sender', 'recipient'])->latest()->latest('id')->paginate(20),
            'leaders' => Thanks::where('created_at', '>=', today()->startOfMonth())->selectRaw('to_id, count(*) as total')
                ->groupBy('to_id')->orderByDesc('total')->limit(5)->get()->load('recipient'),
            'received' => Thanks::where('to_id', $me->id)->count(),
            'people' => User::whereKeyNot($me->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'to_id' => ['required', 'integer', Rule::exists(User::class, 'id'), Rule::notIn([$me->id])],
            'value' => ['required', Rule::in(array_keys(Thanks::VALUES))],
            'message' => ['required', 'string', 'max:300'],
        ], ['to_id.required' => 'Choose who to thank.', 'to_id.not_in' => 'Thank someone else.', 'message.required' => 'Say what they did.']);

        $thanks = Thanks::create($data + ['from_id' => $me->id]);
        $thanks->recipient->notify(new DueDateReminder("{$me->name} thanked you for {$thanks->valueLabel()}", $thanks->message, route('thanks.index', [], false).'#thanks-'.$thanks->id));

        return redirect()->route('thanks.index')->with('status', "Thanks sent to {$thanks->recipient->name}.");
    }

    /**
     * Whoever sent it can take it back; so can people who manage the page.
     */
    public function destroy(Thanks $thanks): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($thanks->from_id === $me->id || $me->can('thanks.edit'), 403);
        $thanks->delete();

        return back()->with('status', 'Removed.');
    }
}
