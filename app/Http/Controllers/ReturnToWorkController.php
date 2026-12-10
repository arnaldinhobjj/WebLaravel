<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\ReturnToWorkInterview;
use App\Support\CurrentUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Return-to-work interviews after sick leave, held by whoever approves leave
 * (never for their own sick leave).
 */
class ReturnToWorkController extends Controller
{
    /** @var array<string, string> */
    public const TABS = ['due' => 'Due', 'done' => 'Done'];

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? (string) $request->query('tab') : 'due';
        $due = LeaveRequest::awaitingReturnToWork()->where('user_id', '!=', $me->id)->with('user')->orderBy('ends_on')->orderBy('id')->get();

        return view('return-to-work.index', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'due' => $due,
            'done' => $tab === 'done'
                ? ReturnToWorkInterview::with(['leaveRequest.user', 'interviewer'])->latest('held_on')->latest('id')->paginate(25)->withQueryString()
                : null,
        ]);
    }

    public function store(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($leave->user_id === $me->id, 403, 'Someone else holds your return-to-work interview.');
        abort_unless($leave->type === 'sick' && $leave->status === 'approved', 404);

        $data = $request->validateWithBag("rtw{$leave->id}", [
            'held_on' => ['required', 'date', 'before_or_equal:today'],
            'fit_for_work' => ['required', 'boolean'],
            'adjustments' => ['nullable', 'required_if:fit_for_work,0', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'held_on.before_or_equal' => 'The interview can’t be in the future.',
            'adjustments.required_if' => 'Say what will change, or when they’ll be fit.',
        ]);
        if ($data['held_on'] <= $leave->ends_on->toDateString()) {
            throw ValidationException::withMessages(['held_on' => 'Hold it once they’re back, after '.$leave->ends_on->format('j M').'.'])->errorBag("rtw{$leave->id}");
        }

        try {
            $leave->returnToWorkInterview()->create([
                'interviewer_id' => $me->id,
                'held_on' => $data['held_on'],
                'fit_for_work' => (bool) $data['fit_for_work'],
                'adjustments' => $data['adjustments'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('return-to-work.index')->with('status', "{$leave->user->name}’s interview was already recorded.");
        }

        return redirect()->route('return-to-work.index')->with('status', "Interview with {$leave->user->name} recorded.");
    }
}
