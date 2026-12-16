<?php

namespace App\Http\Controllers;

use App\Models\LoneWorkSession;
use App\Models\SosAlert;
use App\Support\CurrentUser;
use App\Support\Geo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Lone working: start a session saying where you are and until when, check
 * in regularly, and finish. Monitors see everyone working alone, overdue
 * first, and can mark someone safe once they have reached them.
 */
class LoneWorkingController extends Controller
{
    public function index(): View
    {
        $me = CurrentUser::get();
        $monitoring = $me->can('lone_working.monitor');
        $active = $monitoring
            ? LoneWorkSession::active()->with('user')->orderBy('expected_end_at')->get()->sortByDesc(fn (LoneWorkSession $session): bool => $session->isOverdue())->values()
            : collect();

        $responding = SosAlert::canRespond($me);

        return view('lone-working.index', [
            'mine' => LoneWorkSession::active()->where('user_id', $me->id)->first(),
            'mySos' => SosAlert::open()->where('user_id', $me->id)->with('acknowledgedBy')->latest('raised_at')->first(),
            'responding' => $responding,
            'sosAlerts' => $responding ? SosAlert::open()->with(['user', 'session', 'acknowledgedBy'])->latest('raised_at')->get() : collect(),
            'monitoring' => $monitoring,
            'active' => $active,
            'recent' => LoneWorkSession::whereNotNull('ended_at')->when(! $monitoring, fn ($query) => $query->where('user_id', $me->id))
                ->with(['user', 'endedBy'])->latest('ended_at')->limit(15)->get(),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'location' => ['required', 'string', 'max:120'],
            'activity' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'check_every_minutes' => ['required', 'integer', Rule::in(LoneWorkSession::CHECK_INTERVALS)],
            'finish_at' => ['required', 'date_format:H:i'],
        ], ['location.required' => 'Say where you will be working.']);
        $position = Geo::fromRequest($request);

        $finish = Carbon::today()->setTimeFromTimeString($data['finish_at']);
        if ($finish->lte(now())) {
            $finish->addDay();
        }
        if ($finish->gt(now()->addHours(14))) {
            return back()->withInput()->withErrors(['finish_at' => 'Lone working sessions can last up to 14 hours.']);
        }

        // Locking the person's row makes two starts at once queue, so only one session is opened.
        $started = DB::connection((new LoneWorkSession)->getConnectionName())->transaction(function () use ($me, $data, $finish, $position): bool {
            $me->newQuery()->whereKey($me->id)->lockForUpdate()->first();
            if (LoneWorkSession::active()->where('user_id', $me->id)->exists()) {
                return false;
            }

            LoneWorkSession::create([
                'user_id' => $me->id, 'location' => $data['location'], 'activity' => $data['activity'] ?? null, 'phone' => $data['phone'] ?? null,
                'check_every_minutes' => (int) $data['check_every_minutes'], 'started_at' => now(), 'expected_end_at' => $finish, 'last_check_in_at' => now(),
                'check_in_latitude' => $position['latitude'], 'check_in_longitude' => $position['longitude'], 'check_in_accuracy_metres' => $position['accuracy_metres'],
            ]);

            return true;
        });
        if (! $started) {
            return back()->withErrors(['location' => 'You are already working alone; finish that first.']);
        }

        return redirect()->route('lone-working.index')->with('status', "Stay safe. Check in by {$this->nextDue($me->id)}.");
    }

    public function checkIn(Request $request, LoneWorkSession $session): RedirectResponse
    {
        abort_unless($session->user_id === CurrentUser::get()->id, 403);
        $position = Geo::fromRequest($request);
        $updated = LoneWorkSession::whereKey($session->id)->whereNull('ended_at')->update([
            'last_check_in_at' => now(), 'updated_at' => now(),
            'check_in_latitude' => $position['latitude'], 'check_in_longitude' => $position['longitude'], 'check_in_accuracy_metres' => $position['accuracy_metres'],
        ]);
        abort_if($updated === 0, 422, 'This session has already finished.');

        return back()->with('status', "Checked in. Next check-in by {$this->nextDue($session->user_id)}.");
    }

    /**
     * You finishing, or a monitor marking you safe once they have reached you.
     */
    public function finish(Request $request, LoneWorkSession $session): RedirectResponse
    {
        $me = CurrentUser::get();
        $own = $session->user_id === $me->id;
        abort_unless($own || $me->can('lone_working.monitor'), 403);
        $data = $request->validate(['note' => [$own ? 'nullable' : 'required', 'string', 'max:200']], ['note.required' => 'Say how you checked they are safe.']);

        $updated = LoneWorkSession::whereKey($session->id)->whereNull('ended_at')
            ->update(['ended_at' => now(), 'ended_by_id' => $me->id, 'end_note' => $data['note'] ?? null, 'updated_at' => now()]);
        if ($updated === 0) {
            return back()->with('status', 'That session had already finished.');
        }

        return back()->with('status', $own ? 'Finished. Thanks for checking out.' : "Marked {$session->user->name} as safe.");
    }

    private function nextDue(int $userId): string
    {
        return LoneWorkSession::active()->where('user_id', $userId)->sole()->nextCheckInDue()->format('H:i');
    }
}
