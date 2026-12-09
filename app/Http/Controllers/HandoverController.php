<?php

namespace App\Http\Controllers;

use App\Models\HandoverNote;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Shift handover: notes for the next shift, open follow-ups pinned at the
 * top until someone resolves them, and who has read each note.
 */
class HandoverController extends Controller
{
    public const PER_PAGE = 20;

    public function index(): View
    {
        return view('handover.index', [
            'followUps' => HandoverNote::openFollowUps()->with('user')->oldest('written_at')->get(),
            'notes' => HandoverNote::with(['user', 'acknowledgedBy', 'resolvedBy'])->latest('written_at')->latest('id')->paginate(self::PER_PAGE),
            'currentShift' => HandoverNote::currentShift(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'shift' => ['required', Rule::in(array_keys(HandoverNote::SHIFTS))],
            'body' => ['required', 'string', 'max:2000'],
            'follow_up' => ['nullable', 'string', 'max:300'],
        ], ['body.required' => 'Say how the shift went.']);

        HandoverNote::create($data + ['user_id' => CurrentUser::get()->id, 'written_at' => now()]);

        return redirect()->route('handover.index')->with('status', 'Handover note left for the next shift.');
    }

    /**
     * The next shift has read it. Not your own note, and only once.
     */
    public function acknowledge(HandoverNote $note): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($note->user_id === $me->id, 422, 'Someone from the next shift reads your note.');

        $marked = HandoverNote::whereKey($note->id)->whereNull('acknowledged_at')->update(['acknowledged_by_id' => $me->id, 'acknowledged_at' => now(), 'updated_at' => now()]);

        return back()->with('status', $marked ? 'Marked as read.' : 'Someone has already read it.');
    }

    public function resolve(HandoverNote $note): RedirectResponse
    {
        abort_if($note->follow_up === null, 404);

        $resolved = HandoverNote::whereKey($note->id)->whereNull('resolved_at')->update(['resolved_by_id' => CurrentUser::get()->id, 'resolved_at' => now(), 'updated_at' => now()]);

        return back()->with('status', $resolved ? 'Follow-up resolved.' : 'That follow-up was already resolved.');
    }
}
