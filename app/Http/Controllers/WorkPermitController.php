<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\WorkPermit;
use App\Support\CurrentUser;
use App\Support\Webhooks;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Permits to work: ask with the precautions in place, someone else approves,
 * and the permit is closed once the area is safe.
 */
class WorkPermitController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tabs = array_filter(WorkPermit::TABS, fn (string $label, string $key): bool => $key !== 'approve' || $me->can('work_permits.approve'), ARRAY_FILTER_USE_BOTH);
        $tab = array_key_exists($chosen = (string) $request->string('tab'), $tabs) ? $chosen : 'active';

        return view('permits.index', [
            'permits' => WorkPermit::query()->inTab($tab, $me)->with(['building', 'requester'])
                ->orderBy($tab === 'finished' || $tab === 'all' ? 'starts_at' : 'ends_at', $tab === 'finished' || $tab === 'all' ? 'desc' : 'asc')->orderByDesc('id')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect($tabs)->map(fn (string $label, string $key): int => WorkPermit::query()->inTab($key, $me)->count()),
            'tabs' => $tabs,
            'tab' => $tab,
        ]);
    }

    public function create(Request $request): View
    {
        return view('permits.form', [
            'type' => array_key_exists($chosen = (string) $request->string('type'), WorkPermit::TYPES) ? $chosen : 'hot_work',
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(WorkPermit::TYPES))],
            'title' => ['required', 'string', 'max:160'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
            'done_by' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date', 'after:'.now()->subHour()->toDateTimeString()],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'checks' => ['array'],
            'checks.*' => ['string'],
            'extra_precautions' => ['nullable', 'string', 'max:2000'],
        ], ['starts_at.after' => 'A permit can’t start in the past.', 'ends_at.after' => 'It has to end after it starts.']);

        $from = CarbonImmutable::parse($data['starts_at']);
        if ($from->diffInHours(CarbonImmutable::parse($data['ends_at'])) > WorkPermit::MAX_HOURS) {
            throw ValidationException::withMessages(['ends_at' => 'A permit lasts at most '.WorkPermit::MAX_HOURS.' hours. Ask for another one after that.']);
        }
        $needed = WorkPermit::TYPES[$data['type']]['checks'];
        if (array_diff($needed, $data['checks'] ?? []) !== []) {
            throw ValidationException::withMessages(['checks' => 'Tick every precaution for '.mb_strtolower(WorkPermit::TYPES[$data['type']]['label']).'. If one can’t be met, the work can’t go ahead.']);
        }

        $permit = WorkPermit::create(['checks' => $needed, 'requested_by_id' => CurrentUser::get()->id, 'status' => 'requested'] + $data);

        return redirect()->route('permits.show', $permit)->with('status', "Asked for {$permit->reference()}. Someone else has to approve it before the work starts.");
    }

    public function show(WorkPermit $permit): View
    {
        $permit->load(['building', 'requester', 'decider', 'closer']);

        return view('permits.show', ['permit' => $permit, 'me' => CurrentUser::get()]);
    }

    public function decide(Request $request, WorkPermit $permit, Webhooks $webhooks): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($permit->canBeDecidedBy($me), 403);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_note' => ['nullable', 'required_if:decision,reject', 'string', 'max:300'],
        ], ['decision_note.required_if' => 'Say why, so they can fix it.']);

        if ($data['decision'] === 'approve' && $permit->ends_at->lte(now())) {
            throw ValidationException::withMessages(['decision' => 'Its time has passed. Reject it and ask for a new one.']);
        }

        $this->transition($permit, ['requested'], [
            'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected', 'decided_by_id' => $me->id, 'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);
        if ($permit->status === 'approved') {
            $webhooks->permit('permit.approved', $permit);
        }

        return redirect()->route('permits.show', $permit)->with('status', $data['decision'] === 'approve' ? "Approved {$permit->reference()}." : "Rejected {$permit->reference()}.");
    }

    /**
     * Closes it out: the work is finished and the area left safe.
     */
    public function close(Request $request, WorkPermit $permit): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($permit->canBeClosedBy($me), 403);
        $data = $request->validate([
            'area_safe' => ['accepted'],
            'close_note' => ['nullable', 'string', 'max:300'],
        ], ['area_safe.accepted' => 'Confirm the area is safe and tidy before closing it.']);

        $this->transition($permit, ['approved'], ['status' => 'closed', 'closed_by_id' => $me->id, 'closed_at' => now(), 'close_note' => $data['close_note'] ?? null]);

        return redirect()->route('permits.show', $permit)->with('status', "Closed {$permit->reference()}.");
    }

    public function cancel(WorkPermit $permit): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($permit->canBeCancelledBy($me), 403);
        $this->transition($permit, ['requested', 'approved'], ['status' => 'cancelled', 'closed_by_id' => $me->id, 'closed_at' => now()]);

        return redirect()->route('permits.show', $permit)->with('status', "Cancelled {$permit->reference()}.");
    }

    /**
     * Saves only while the permit is still in one of the given statuses, so
     * a permit someone has just cancelled or closed can't be approved again.
     *
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function transition(WorkPermit $permit, array $from, array $changes): void
    {
        $attributes = $permit->newInstance()->forceFill($changes)->getAttributes();
        $saved = WorkPermit::whereKey($permit->id)->whereIn('status', $from)->update([...$attributes, 'updated_at' => now()]);
        abort_unless($saved === 1, 409, 'Someone else has just changed this permit; reload the page.');
        $permit->forceFill($changes)->syncOriginal();
    }
}
