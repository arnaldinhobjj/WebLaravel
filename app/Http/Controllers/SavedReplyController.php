<?php

namespace App\Http\Controllers;

use App\Models\SavedReply;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Each person's saved replies, inserted from the reply box on a ticket.
 */
class SavedReplyController extends Controller
{
    public function index(): View
    {
        return view('tickets.saved-replies', [
            'replies' => CurrentUser::get()->savedReplies,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $me = CurrentUser::get();

        if ($me->savedReplies()->count() >= SavedReply::MAX_PER_PERSON) {
            throw ValidationException::withMessages(['name' => 'You can save up to '.SavedReply::MAX_PER_PERSON.' replies. Delete one first.']);
        }

        $reply = $me->savedReplies()->create($data);

        return redirect()->route('tickets.replies.index')->with('status', "Saved “{$reply->name}”.");
    }

    public function update(Request $request, SavedReply $reply): RedirectResponse
    {
        $this->ensureMine($reply);
        $reply->update($this->validated($request));

        return redirect()->route('tickets.replies.index')->with('status', "Updated “{$reply->name}”.");
    }

    public function destroy(SavedReply $reply): RedirectResponse
    {
        $this->ensureMine($reply);
        $reply->delete();

        return redirect()->route('tickets.replies.index')->with('status', "Deleted “{$reply->name}”.");
    }

    /**
     * @return array{name: string, body: string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
    }

    /** Someone else's saved reply answers 404, so ids don't reveal anything. */
    private function ensureMine(SavedReply $reply): void
    {
        abort_unless($reply->user_id === CurrentUser::get()->id, 404);
    }
}
