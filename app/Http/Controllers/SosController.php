<?php

namespace App\Http\Controllers;

use App\Models\SosAlert;
use App\Support\CurrentUser;
use App\Support\SosAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The SOS button: raise an alert, say you are dealing with one, and close it.
 */
class SosController extends Controller
{
    public function store(Request $request, SosAlerts $alerts): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'location' => ['nullable', 'string', 'max:160'],
        ]);

        // A second press while one is waiting for an answer doesn't open another.
        $open = SosAlert::open()->where('user_id', $me->id)->whereNull('acknowledged_at')->latest('raised_at')->first();
        if ($open !== null) {
            $alerts->alert($open->load(['user', 'session']), email: false);

            return redirect()->route('lone-working.index')->with('status', "Your SOS from {$open->raised_at->format('H:i')} has been sent again. Help is being called.");
        }

        $alerts->raise($me, [
            'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
            'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
            'accuracy_metres' => isset($data['accuracy']) ? (int) min(round((float) $data['accuracy']), 100000) : null,
            'location' => $data['location'] ?? null,
        ]);

        return redirect()->route('lone-working.index')->with('status', 'SOS sent. Whoever is on call and the lone working monitors have been alerted.');
    }

    public function acknowledge(SosAlert $alert): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless(SosAlert::canRespond($me), 403);

        $updated = SosAlert::whereKey($alert->id)->whereNull('acknowledged_at')->whereNull('resolved_at')
            ->update(['acknowledged_by_id' => $me->id, 'acknowledged_at' => now(), 'updated_at' => now()]);

        return redirect()->to(route('lone-working.index').'#sos-'.$alert->id)->with('status', $updated
            ? "You are dealing with {$alert->user->name}’s SOS. The others can see that."
            : 'Someone is already dealing with that SOS.');
    }

    /**
     * Closing it: whoever responds, with how it ended, or the person who raised it (a false alarm).
     */
    public function resolve(Request $request, SosAlert $alert): RedirectResponse
    {
        $me = CurrentUser::get();
        $own = $alert->user_id === $me->id;
        abort_unless($own || SosAlert::canRespond($me), 403);
        $data = $request->validate(['note' => [$own ? 'nullable' : 'required', 'string', 'max:200']], ['note.required' => 'Say how it was resolved.']);

        $updated = SosAlert::whereKey($alert->id)->whereNull('resolved_at')->update([
            'resolved_by_id' => $me->id, 'resolved_at' => now(), 'resolve_note' => ($data['note'] ?? null) ?: ($own ? 'Cancelled by them: I’m OK.' : null), 'updated_at' => now(),
        ]);

        return redirect()->route('lone-working.index')->with('status', $updated ? 'SOS closed.' : 'That SOS was already closed.');
    }
}
