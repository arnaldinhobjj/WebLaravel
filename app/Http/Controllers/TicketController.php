<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\StoredFile;
use App\Models\Ticket;
use App\Models\TicketActivity;
use App\Models\TicketRequestType;
use App\Models\User;
use App\Services\Files\FileStore;
use App\Support\Csv;
use App\Support\CurrentUser;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $filters = $request->only(self::FILTERS);
        $status = $filters['status'] ?? 'active';

        $base = Ticket::query()->visibleTo($me)->filteredBy($filters, $me);

        $counts = (clone $base)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $tickets = (clone $base)
            ->with(['requester', 'assignee'])
            ->withCount('comments')
            ->inStatusTab($status)
            ->sortedBy((string) ($filters['sort'] ?? 'updated'))
            ->paginate(15)
            ->withQueryString();

        return view('tickets.index', [
            'tickets' => $tickets,
            'filters' => $filters,
            'status' => $status,
            'counts' => $counts,
            'activeCount' => collect(TicketStatus::active())->sum(fn ($s) => $counts[$s->value] ?? 0),
            'savedViews' => $me->savedTicketViews,
            'users' => User::orderBy('name')->get(),
            'me' => $me,
        ]);
    }

    /**
     * The ticket list as a CSV file, with the same tab, filters and order as
     * the page, and only the tickets you may see.
     */
    public function export(Request $request): StreamedResponse
    {
        $me = CurrentUser::get();
        $filters = $request->only(self::FILTERS);

        $tickets = Ticket::query()
            ->visibleTo($me)
            ->filteredBy($filters, $me)
            ->inStatusTab((string) ($filters['status'] ?? 'active'))
            ->sortedBy((string) ($filters['sort'] ?? 'updated'))
            ->orderBy('id') // a stable order, so no ticket is skipped or repeated between chunks
            ->with(['requester', 'assignee'])
            ->when($withTime = $me->can('tickets.edit'), fn ($query) => $query->withSum('timeEntries as minutes_spent', 'minutes'));
        $withRating = $withTime;

        return response()->streamDownload(function () use ($tickets, $withTime, $withRating) {
            $out = fopen('php://output', 'w');
            // Time spent is for the people working on tickets, who see it on the ticket page.
            // So are the requester's ratings, which they see on the ticket page.
            fputcsv($out, ['Ticket', 'Subject', 'Status', 'Priority', 'Category', 'Requester', 'Assignee', 'Due', 'Created', 'Updated', 'First reply', 'Resolved', ...($withTime ? ['Time spent (min)'] : []), ...($withRating ? ['Rating', 'Rating comment'] : []), 'Link'], escape: '');
            $tickets->chunk(500, function ($chunk) use ($out, $withTime, $withRating) {
                foreach ($chunk as $ticket) {
                    fputcsv($out, array_map(Csv::safe(...), [
                        $ticket->id,
                        $ticket->subject,
                        $ticket->status->label(),
                        $ticket->priority->label(),
                        $ticket->categoryLabel(),
                        $ticket->requester?->name,
                        $ticket->assignee?->name,
                        $ticket->due_on?->toDateString(),
                        $ticket->created_at?->format('Y-m-d H:i'),
                        $ticket->updated_at?->format('Y-m-d H:i'),
                        $ticket->first_replied_at?->format('Y-m-d H:i'),
                        $ticket->resolved_at?->format('Y-m-d H:i'),
                        ...($withTime ? [(int) $ticket->minutes_spent] : []),
                        ...($withRating ? [$ticket->satisfactionLabel(), $ticket->satisfaction_note] : []),
                        route('tickets.show', $ticket),
                    ]), escape: '');
                }
            });
            fclose($out);
        }, 'tickets-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request): View
    {
        $requestTypes = TicketRequestType::active()->orderBy('name')->get();

        return view('tickets.create', [
            'requestTypes' => $requestTypes,
            'requestType' => $requestTypes->firstWhere('id', (int) $request->query('type', old('request_type_id'))),
            'users' => User::orderBy('name')->get(),
            'workload' => self::workload(),
            'prefill' => $request->only(['subject', 'category', 'priority', 'description', 'due_on']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // A form from the request catalogue brings its own questions; the description is then optional.
        $requestType = $request->filled('request_type_id')
            ? TicketRequestType::active()->findOrFail((int) $request->input('request_type_id'))
            : null;
        $answers = $requestType ? $request->validate($requestType->answerRules(), [], $requestType->answerNames())['answers'] ?? [] : [];

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'description' => [$requestType ? 'nullable' : 'required', 'string', 'max:10000'],
            'category' => ['required', Rule::in(array_keys(Ticket::CATEGORIES))],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'assignee_id' => ['nullable', Rule::exists(User::class, 'id')],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            ...self::FILE_RULES,
        ]);
        $uploads = $this->acceptableUploads($request);

        $actor = CurrentUser::get();
        // Without the assign permission the field isn't shown, so a value is ignored.
        $assignee = $actor->can('tickets.assign') ? ($data['assignee_id'] ?? null) : null;
        unset($data['assignee_id'], $data['files']);
        if ($requestType) {
            $data['description'] = trim($requestType->answersText($answers)."\n\n".($data['description'] ?? ''));
            $data['request_type_id'] = $requestType->id;
            if ($data['description'] === '') {
                $data['description'] = $requestType->name;
            }
        }

        $ticket = Ticket::open($data, $actor);
        foreach ($uploads as $upload) {
            app(FileStore::class)->attach($actor, 'ticket', (string) $ticket->id, $upload);
        }
        if ($assignee) {
            $ticket->applyChanges(['assignee_id' => (int) $assignee], $actor);
        }

        return redirect()->route('tickets.show', $ticket)->with('status', "Ticket #{$ticket->id} created.");
    }

    public function show(Ticket $ticket): View
    {
        $this->ensureVisible($ticket);
        $me = CurrentUser::get();
        $ticket->load(['requester', 'assignee', 'activities.user', 'duplicateOf']);
        $ticket->setRelation('activities', $ticket->activities->filter(fn (TicketActivity $activity): bool => $activity->isVisibleTo($me))->values());
        $replies = $ticket->activities->filter(fn (TicketActivity $activity): bool => $activity->isWritten());
        $replyIds = $replies->map(fn ($activity) => (string) $activity->id)->values()->all();
        $mentioned = $replies->flatMap(fn ($reply) => TicketActivity::mentionedUsernames((string) $reply->body))->unique()->values()->all();

        return view('tickets.show', [
            'ticket' => $ticket,
            'replyFiles' => StoredFile::where('attachable_type', 'ticket_reply')->whereIn('attachable_id', $replyIds)->get()->groupBy('attachable_id'),
            'users' => User::orderBy('name')->get(),
            'me' => CurrentUser::get(),
            'following' => $ticket->isFollowedBy(CurrentUser::get()),
            'savedReplies' => CurrentUser::get()->savedReplies,
            'timeEntries' => CurrentUser::get()->can('tickets.edit') ? $ticket->timeEntries()->with('user')->latest()->latest('id')->get() : collect(),
            'mentionNames' => $mentioned === [] ? [] : User::whereIn('username', $mentioned)->pluck('name', 'username')->all(),
            'duplicates' => $ticket->duplicates()->visibleTo(CurrentUser::get())->orderBy('id')->get(['id', 'subject']),
            'followerCount' => $ticket->followers()->count(),
            'related' => $ticket->relatedTicketsFor($me)->get(['id', 'subject', 'status']),
            'workload' => $me->can('tickets.assign') ? self::workload() : [],
            'canRate' => $ticket->canBeRatedBy($me),
        ]);
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->ensureVisible($ticket);
        // The details form sends the waiting date back as it was: an unchanged one isn't a change
        // (leaving Waiting clears it, and one already past waits for the housekeeping run).
        if ($request->has('waiting_until') && (string) $request->input('waiting_until') === (string) $ticket->waiting_until?->toDateString()) {
            $request->request->remove('waiting_until');
        }
        $data = $request->validate([
            'status' => ['sometimes', Rule::enum(TicketStatus::class)],
            'priority' => ['sometimes', Rule::enum(TicketPriority::class)],
            'category' => ['sometimes', Rule::in(array_keys(Ticket::CATEGORIES))],
            'assignee_id' => ['sometimes', 'nullable', Rule::exists(User::class, 'id')],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'waiting_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:today',
                Rule::prohibitedIf(fn (): bool => $request->input('status', $ticket->status->value) !== TicketStatus::Waiting->value)],
        ], [
            'waiting_until.prohibited' => 'Only a waiting ticket can wait until a date. Set the status to Waiting too.',
            'waiting_until.after' => 'Pick a day after today.',
        ]);

        if (array_intersect_key($data, array_flip(['status', 'priority', 'category', 'due_on', 'waiting_until'])) !== []) {
            Gate::authorize('tickets.edit');
        }
        if (array_key_exists('assignee_id', $data)) {
            Gate::authorize('tickets.assign');
            $data['assignee_id'] = $data['assignee_id'] ? (int) $data['assignee_id'] : null;
        }

        $changed = $ticket->applyChanges($data, CurrentUser::get());

        return back()->with('status', $changed ? 'Ticket updated.' : 'Nothing changed.');
    }

    /**
     * Changes the status, priority or assignee of several tickets at once,
     * from the ticket list. Each ticket is changed as on its own page (logged,
     * with emails and ticket actions); tickets you may not see are skipped.
     */
    public function bulkUpdate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tickets' => ['required', 'array', 'min:1', 'max:'.self::MAX_BULK],
            'tickets.*' => ['integer'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'assignee' => ['nullable', 'string', 'max:20', function (string $attribute, string $value, Closure $fail): void {
                if ($value !== 'none' && ! (ctype_digit($value) && User::whereKey((int) $value)->exists())) {
                    $fail('Choose someone to assign the tickets to.');
                }
            }],
        ], [
            'tickets.required' => 'Select at least one ticket.',
            'tickets.max' => 'Select at most '.self::MAX_BULK.' tickets at a time.',
        ]);

        $changes = array_filter([
            'status' => $data['status'] ?? null,
            'priority' => $data['priority'] ?? null,
        ]);
        if ($changes !== []) {
            Gate::authorize('tickets.edit');
        }
        if (! empty($data['assignee'])) {
            Gate::authorize('tickets.assign');
            $changes['assignee_id'] = $data['assignee'] === 'none' ? null : (int) $data['assignee'];
        }
        if ($changes === []) {
            return back()->withErrors(['bulk' => 'Choose what to change for the selected tickets.']);
        }

        $actor = CurrentUser::get();
        $tickets = Ticket::query()->visibleTo($actor)->whereIn('id', array_map('intval', $data['tickets']))->get();

        $changed = $tickets->filter(fn (Ticket $ticket): bool => $ticket->applyChanges($changes, $actor) > 0)->count();

        return back()->with('status', match ($changed) {
            0 => 'Nothing changed.',
            1 => '1 ticket updated.',
            default => "{$changed} tickets updated.",
        });
    }

    public function comment(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->ensureVisible($ticket);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'internal' => ['sometimes', 'boolean'],
            ...self::FILE_RULES,
        ]);
        $internal = $request->boolean('internal');
        if ($internal && $request->file('files', []) !== []) {
            throw ValidationException::withMessages(['files' => 'Internal notes can’t have files. Post them in a reply, or leave the note without them.']);
        }
        $uploads = $this->acceptableUploads($request);

        if (! empty($data['status']) || $internal) {
            Gate::authorize('tickets.edit');
        }

        $actor = CurrentUser::get();
        $reply = $internal
            ? $ticket->addNote($data['body'], $actor)
            : $ticket->addComment($data['body'], $actor, reopen: empty($data['status']));
        foreach ($uploads as $upload) {
            app(FileStore::class)->attach($actor, 'ticket_reply', (string) $reply->id, $upload);
        }

        if (! empty($data['status'])) {
            $ticket->applyChanges(['status' => $data['status']], $actor);
        }

        return redirect()->to(route('tickets.show', $ticket).'#latest')->with('status', $internal ? 'Internal note added.' : 'Reply posted.');
    }

    /**
     * Changes a reply or internal note, by its author, within a few minutes
     * of posting it. No new emails go out; the reply is marked as edited.
     */
    public function editComment(Request $request, Ticket $ticket, TicketActivity $activity): RedirectResponse
    {
        $me = CurrentUser::get();
        $this->ensureVisible($ticket);
        abort_unless($activity->ticket_id === $ticket->id && $activity->isWritten() && $activity->isVisibleTo($me), 404);
        abort_unless($activity->isEditableBy($me), 403, 'Replies can only be changed by their author, within '.Ticket::REPLY_EDIT_MINUTES.' minutes of posting.');

        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        if ($data['body'] !== $activity->body) {
            $activity->update(['body' => $data['body'], 'edited_at' => now()]);
        }

        return redirect()->to(route('tickets.show', $ticket)."#reply-{$activity->id}")->with('status', 'Reply updated.');
    }

    /**
     * The requester's rating of a resolved or closed ticket. They can change
     * it later; each rating is noted on the timeline.
     */
    public function rate(Request $request, Ticket $ticket): RedirectResponse
    {
        $me = CurrentUser::get();
        $this->ensureVisible($ticket);
        abort_unless($ticket->canBeRatedBy($me), 403, 'Only the person who opened a ticket can rate it, once it is resolved.');

        $data = $request->validate([
            'satisfaction' => ['required', Rule::in(array_keys(Ticket::SATISFACTION))],
            'satisfaction_note' => ['nullable', 'string', 'max:500'],
        ]);
        $ticket->rate($data['satisfaction'], $data['satisfaction_note'] ?? null, $me);

        return back()->with('status', 'Thanks for rating the help you got.');
    }

    /**
     * How many active tickets each person is assigned, by user id, for the
     * assignee pickers.
     *
     * @return array<int, int>
     */
    private static function workload(): array
    {
        return Ticket::query()->active()->whereNotNull('assignee_id')
            ->selectRaw('assignee_id, count(*) as total')
            ->groupBy('assignee_id')
            ->pluck('total', 'assignee_id')
            ->mapWithKeys(fn ($total, $assignee): array => [(int) $assignee => (int) $total])
            ->all();
    }

    /** The most tickets changed at once from the list (a page has 15; this leaves room for larger pages). */
    private const MAX_BULK = 100;

    /** The query string of the ticket list, also used by its CSV export. */
    public const FILTERS = ['q', 'status', 'priority', 'category', 'assignee', 'requester', 'following', 'due', 'replied', 'targets', 'resolved_within', 'sort'];

    /** Optional files on a new ticket or a reply. */
    private const FILE_RULES = [
        'files' => ['nullable', 'array', 'max:10'],
        'files.*' => ['file'],
    ];

    /**
     * Checks every upload against the file limits before anything is saved.
     *
     * @return list<UploadedFile>
     */
    private function acceptableUploads(Request $request): array
    {
        $uploads = array_values($request->file('files', []));
        foreach ($uploads as $upload) {
            app(FileStore::class)->assertAcceptable($upload);
        }

        return $uploads;
    }

    /**
     * Other people's tickets answer 404 rather than 403, so ticket numbers don't reveal anything.
     */
    private function ensureVisible(Ticket $ticket): void
    {
        abort_unless($ticket->isVisibleTo(CurrentUser::get()), 404);
    }
}
