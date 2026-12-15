<?php

namespace App\Http\Controllers;

use App\Models\AfterHoursRequest;
use App\Models\Building;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Out-of-hours access: ask to be on site in the evening, overnight or at
 * the weekend; security approves or declines and keeps tonight's list.
 */
class AfterHoursController extends Controller
{
    /** @var array<string, string> */
    public const TABS = ['tonight' => 'Tonight', 'pending' => 'Waiting', 'upcoming' => 'Coming up', 'mine' => 'Mine'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $approver = $me->can('after_hours.approve');
        $tab = (string) $request->query('tab');
        if (! array_key_exists($tab, self::TABS) || (! $approver && $tab !== 'mine')) {
            $tab = $approver ? 'tonight' : 'mine';
        }
        [$from, $until] = AfterHoursRequest::tonight();

        $query = AfterHoursRequest::with(['user', 'building', 'decidedBy']);
        $requests = match ($tab) {
            'tonight' => $query->where('status', 'approved')->overlapping($from, $until)->orderBy('starts_at')->get(),
            'pending' => $query->where('status', 'pending')->where('ends_at', '>', now())->orderBy('starts_at')->get(),
            'upcoming' => $query->where('status', 'approved')->where('starts_at', '>=', $until)->orderBy('starts_at')->get(),
            default => $query->where('user_id', $me->id)->orderByDesc('starts_at')->limit(50)->get(),
        };

        return view('after-hours.index', [
            'tab' => $tab,
            'approver' => $approver,
            'requests' => $requests,
            'tonightUntil' => $until,
            'pendingCount' => $approver ? AfterHoursRequest::where('status', 'pending')->where('ends_at', '>', now())->count() : 0,
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('request', [
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.now()->startOfMinute()->subMinutes(15)->format('Y-m-d H:i')],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'building_id' => ['required', 'integer', Rule::exists(Building::class, 'id')],
            'area' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:300'],
        ], [
            'starts_at.after_or_equal' => 'The start can’t be in the past.',
            'ends_at.after' => 'The end must be after the start.',
            'building_id.required' => 'Pick the building.',
            'reason.required' => 'Say what you need to do.',
        ]);

        $me = CurrentUser::get();
        $startsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['starts_at']);
        $endsAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['ends_at']);
        if ($startsAt->diffInMinutes($endsAt) > AfterHoursRequest::MAX_HOURS * 60) {
            throw ValidationException::withMessages(['ends_at' => 'One request can cover up to '.AfterHoursRequest::MAX_HOURS.' hours.'])->errorBag('request');
        }
        if (! AfterHoursRequest::isOutOfHours($startsAt, $endsAt)) {
            throw ValidationException::withMessages(['starts_at' => 'That’s all within normal hours (weekdays '.AfterHoursRequest::OPENS_AT.':00–'.AfterHoursRequest::CLOSES_AT.':00), so no request is needed.'])->errorBag('request');
        }

        $created = DB::connection((new AfterHoursRequest)->getConnectionName())->transaction(function () use ($me, $data, $startsAt, $endsAt): ?AfterHoursRequest {
            $me->newQuery()->whereKey($me->id)->lockForUpdate()->first();
            if (AfterHoursRequest::where('user_id', $me->id)->live()->overlapping($startsAt, $endsAt)->exists()) {
                return null;
            }

            return AfterHoursRequest::create([
                'user_id' => $me->id, 'building_id' => $data['building_id'], 'area' => $data['area'] ?? null,
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'reason' => $data['reason'],
            ]);
        });

        if ($created === null) {
            throw ValidationException::withMessages(['starts_at' => 'You already have a request covering some of that time.'])->errorBag('request');
        }

        // Tonight's requests can't wait for the morning reminder.
        if ($created->starts_at->lt(AfterHoursRequest::tonight()[1])) {
            $approvers = User::with(['tags', 'department.tags'])->whereKeyNot($me->id)->get()
                ->filter(fn (User $user): bool => $user->hasPermission('after_hours.approve'));
            Notification::send($approvers, new DueDateReminder(
                "Out of hours tonight: {$me->name}",
                "{$created->when()} · {$created->reason}",
                route('after-hours.index', ['tab' => 'pending'], false).'#request-'.$created->id,
            ));
        }

        return redirect()->route('after-hours.index', ['tab' => 'mine'])->with('status', 'Request sent to security.');
    }

    public function approve(Request $request, AfterHoursRequest $afterHours): RedirectResponse
    {
        return $this->decide($request, $afterHours, 'approved');
    }

    public function decline(Request $request, AfterHoursRequest $afterHours): RedirectResponse
    {
        return $this->decide($request, $afterHours, 'declined');
    }

    /**
     * Withdraw your own request before it ends.
     */
    public function cancel(AfterHoursRequest $afterHours): RedirectResponse
    {
        abort_unless($afterHours->user_id === CurrentUser::get()->id, 403);
        abort_unless(in_array($afterHours->status, ['pending', 'approved'], true) && $afterHours->ends_at->isFuture(), 422, 'That request can no longer be cancelled.');
        $updated = AfterHoursRequest::whereKey($afterHours->id)->whereIn('status', ['pending', 'approved'])->update(['status' => 'cancelled', 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'That request has just been decided; reload the page.');

        return back()->with('status', 'Request cancelled.');
    }

    private function decide(Request $request, AfterHoursRequest $afterHours, string $status): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($afterHours->user_id === $me->id, 403, 'Someone else has to decide your own request.');
        $data = $request->validateWithBag('decide'.$afterHours->id, [
            'decision_note' => ['nullable', 'string', 'max:300', Rule::requiredIf($status === 'declined')],
        ], ['decision_note.required' => 'Say why it is declined.']);

        $updated = AfterHoursRequest::whereKey($afterHours->id)->where('status', 'pending')->where('ends_at', '>', now())
            ->update(['status' => $status, 'decided_by_id' => $me->id, 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null]);
        if ($updated === 0) {
            return back()->with('status', 'That request was already dealt with, or has passed.');
        }

        $afterHours->refresh();
        $afterHours->user->notify(new DueDateReminder(
            ($status === 'approved' ? 'Out of hours approved: ' : 'Out of hours declined: ').$afterHours->when(),
            collect([$me->name, $afterHours->decision_note])->filter()->implode(' · '),
            route('after-hours.index', ['tab' => 'mine'], false),
        ));

        return back()->with('status', ($status === 'approved' ? 'Approved: ' : 'Declined: ').$afterHours->user->name.', '.$afterHours->when().'.');
    }
}
