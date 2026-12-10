<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WhistleblowingMessage;
use App\Models\WhistleblowingReport;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Whistleblowing: anyone raises a concern, by name or anonymously; those
 * who handle reports acknowledge them within a week, talk to the reporter
 * through the report, and close it with feedback within three months.
 */
class WhistleblowingController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $handles = $me->hasPermission('whistleblowing.manage');
        $tab = $request->query('tab') === 'closed' ? 'closed' : 'open';

        return view('whistleblowing.index', [
            'handles' => $handles,
            'tab' => $tab,
            'reports' => $handles
                ? WhistleblowingReport::query()->when($tab === 'open', fn ($query) => $query->where('status', '!=', 'closed'), fn ($query) => $query->where('status', 'closed'))
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get()
                : collect(),
            'mine' => WhistleblowingReport::where('reporter_id', $me->id)->where('anonymous', false)->orderByDesc('created_at')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(WhistleblowingReport::CATEGORIES))],
            'summary' => ['required', 'string', 'max:150'],
            'details' => ['required', 'string', 'max:5000'],
            'anonymous' => ['nullable', 'boolean'],
        ], [
            'summary.required' => 'Give it a short title.',
            'details.required' => 'Say what you’ve seen or know: what, when, where and who, as far as you can.',
        ]);

        $anonymous = (bool) ($data['anonymous'] ?? false);
        $code = $anonymous ? WhistleblowingReport::newAccessCode() : null;
        $report = WhistleblowingReport::create([
            'reference' => WhistleblowingReport::newReference(),
            'category' => $data['category'],
            'summary' => trim($data['summary']),
            'details' => trim($data['details']),
            'reporter_id' => $anonymous ? null : CurrentUser::get()->id,
            'anonymous' => $anonymous,
            'access_code_hash' => $code === null ? null : Hash::make(WhistleblowingReport::normaliseCode($code)),
            'status' => 'received',
        ]);

        // Handlers learn only that a report arrived, never who sent it or what it says.
        Notification::send(
            User::whoCan('whistleblowing.manage')->reject(fn (User $user): bool => $user->id === $report->reporter_id),
            new DueDateReminder("Whistleblowing report {$report->reference}", 'Acknowledge it by '.$report->acknowledgeBy()->format('D j M').'.', route('whistleblowing.show', $report)),
        );

        if ($anonymous) {
            $request->session()->push(WhistleblowingReport::SESSION_KEY, $report->id);

            return redirect()->route('whistleblowing.show', $report)->with('whistleblowing_code', $code);
        }

        return redirect()->route('whistleblowing.show', $report)->with('status', "Thank you. {$report->reference} has been sent in confidence.");
    }

    public function followUpForm(): View
    {
        return view('whistleblowing.follow-up');
    }

    /**
     * Opens an anonymous report for this browser session from its reference
     * and access code.
     */
    public function followUp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:40'],
        ]);

        $report = WhistleblowingReport::openedBy($data['reference'], $data['code']);
        if (! $report) {
            throw ValidationException::withMessages(['code' => 'That reference and code don’t match a report.']);
        }

        if (! in_array($report->id, (array) $request->session()->get(WhistleblowingReport::SESSION_KEY, []), true)) {
            $request->session()->push(WhistleblowingReport::SESSION_KEY, $report->id);
        }

        return redirect()->route('whistleblowing.show', $report);
    }

    public function show(WhistleblowingReport $whistleblowingReport): View
    {
        $me = CurrentUser::get();
        abort_unless($whistleblowingReport->isVisibleTo($me), 404);

        return view('whistleblowing.show', [
            'report' => $whistleblowingReport->load(['reporter', 'handler']),
            'messages' => $whistleblowingReport->messages()->with('user')->orderBy('id')->get(),
            'asReporter' => $whistleblowingReport->isReporterView($me),
            'handles' => $me->hasPermission('whistleblowing.manage'),
        ]);
    }

    public function message(Request $request, WhistleblowingReport $whistleblowingReport): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($whistleblowingReport->isVisibleTo($me), 404);
        abort_if($whistleblowingReport->isClosed(), 409, 'This report is closed.');

        $data = $request->validateWithBag('message', ['body' => ['required', 'string', 'max:3000']], ['body.required' => 'Write a message first.']);
        $fromReporter = $whistleblowingReport->isReporterView($me);

        WhistleblowingMessage::create([
            'whistleblowing_report_id' => $whistleblowingReport->id,
            'from_reporter' => $fromReporter,
            'user_id' => $fromReporter && $whistleblowingReport->anonymous ? null : $me->id,
            'body' => trim($data['body']),
        ]);

        if ($fromReporter) {
            $handlers = $whistleblowingReport->handler ? collect([$whistleblowingReport->handler]) : User::whoCan('whistleblowing.manage');
            Notification::send($handlers->reject(fn (User $user): bool => $user->id === $me->id), new DueDateReminder("New message on {$whistleblowingReport->reference}", 'The person who raised it has replied.', route('whistleblowing.show', $whistleblowingReport)));
        } elseif ($whistleblowingReport->reporter && $whistleblowingReport->reporter_id !== $me->id) {
            $whistleblowingReport->reporter->notify(new DueDateReminder("Reply on {$whistleblowingReport->reference}", 'There’s a new message about the concern you raised.', route('whistleblowing.show', $whistleblowingReport)));
        }

        return redirect()->route('whistleblowing.show', $whistleblowingReport)->with('status', 'Message sent.');
    }

    public function acknowledge(WhistleblowingReport $whistleblowingReport): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($whistleblowingReport->reporter_id === $me->id, 403, 'Someone else has to handle a report you raised.');

        $changed = WhistleblowingReport::whereKey($whistleblowingReport->id)->where('status', 'received')
            ->update(['status' => 'investigating', 'acknowledged_at' => now(), 'handler_id' => $me->id, 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Someone has already picked this up; reload the page.');

        $whistleblowingReport->reporter?->notify(new DueDateReminder("{$whistleblowingReport->reference} is being looked into", 'Your concern has been received and someone is looking into it.', route('whistleblowing.show', $whistleblowingReport)));

        return redirect()->route('whistleblowing.show', $whistleblowingReport)->with('status', 'Acknowledged. You’re handling it; give feedback by '.$whistleblowingReport->fresh()->feedbackBy()->format('j M Y').'.');
    }

    public function close(Request $request, WhistleblowingReport $whistleblowingReport): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($whistleblowingReport->reporter_id === $me->id, 403, 'Someone else has to handle a report you raised.');

        $data = $request->validateWithBag('close', [
            'outcome' => ['required', 'string', 'max:5000'],
        ], ['outcome.required' => 'Write the feedback the person who raised it will see.']);

        $changed = WhistleblowingReport::whereKey($whistleblowingReport->id)->where('status', 'investigating')
            ->update(['status' => 'closed', 'outcome' => trim($data['outcome']), 'closed_at' => now(), 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'Acknowledge it first, or reload the page: it may already be closed.');

        $whistleblowingReport->reporter?->notify(new DueDateReminder("{$whistleblowingReport->reference} is closed", 'There’s feedback on the concern you raised.', route('whistleblowing.show', $whistleblowingReport)));

        return redirect()->route('whistleblowing.show', $whistleblowingReport)->with('status', 'Closed. The person who raised it can read the feedback.');
    }
}
