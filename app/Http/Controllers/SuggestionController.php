<?php

namespace App\Http\Controllers;

use App\Models\Suggestion;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The suggestion box: post an idea (anonymously if you like), vote for the
 * ones you want, and see what managers decided.
 */
class SuggestionController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Suggestion::TABS) ? $chosen : 'open';

        return view('suggestions.index', [
            'suggestions' => Suggestion::inTab($tab)->with(['user', 'respondedBy'])
                ->withCount('voters')
                ->withExists(['voters as voted' => fn ($query) => $query->where('users.id', $me->id)])
                ->orderByDesc('voters_count')->latest()->get(),
            'tab' => $tab,
            'counts' => collect(Suggestion::TABS)->map(fn (array $statuses): int => Suggestion::whereIn('status', $statuses)->count()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'anonymous' => ['nullable', 'boolean'],
        ], ['body.required' => 'Say a little more about the idea.']);

        $suggestion = Suggestion::create([
            'title' => $data['title'], 'body' => $data['body'],
            'user_id' => $request->boolean('anonymous') ? null : CurrentUser::get()->id,
        ]);

        return redirect()->route('suggestions.index')->with('status', "Thanks, “{$suggestion->title}” is in the box.");
    }

    /**
     * Add your vote, or take it back.
     */
    public function vote(Suggestion $suggestion): RedirectResponse
    {
        abort_unless(in_array($suggestion->status, Suggestion::TABS['open'], true), 422, 'Voting has closed on this one.');
        $changes = $suggestion->voters()->toggle([CurrentUser::get()->id]);

        return back()->with('status', $changes['attached'] !== [] ? 'Vote added.' : 'Vote taken back.');
    }

    public function respond(Request $request, Suggestion $suggestion): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Suggestion::STATUSES))],
            'response' => ['nullable', 'required_if:status,declined', 'string', 'max:500'],
        ], ['response.required_if' => 'Say why it is not going ahead.']);

        $me = CurrentUser::get();
        $suggestion->update($data + ['responded_by_id' => $me->id, 'responded_at' => now()]);

        if ($suggestion->user && $suggestion->user_id !== $me->id) {
            $suggestion->user->notify(new DueDateReminder(
                "Your suggestion “{$suggestion->title}”: {$suggestion->statusLabel()}",
                $suggestion->response ?? '',
                route('suggestions.index', ['tab' => in_array($suggestion->status, Suggestion::TABS['open'], true) ? 'open' : 'closed'], false).'#suggestion-'.$suggestion->id,
            ));
        }

        return back()->with('status', "“{$suggestion->title}” is now {$suggestion->statusLabel()}.");
    }

    public function destroy(Suggestion $suggestion): RedirectResponse
    {
        $suggestion->delete();

        return redirect()->route('suggestions.index')->with('status', "Removed “{$suggestion->title}”.");
    }
}
