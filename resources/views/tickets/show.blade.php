@extends('layouts.app')

@section('title', "#{$ticket->id} {$ticket->subject}")

@section('search')
    @include('tickets.partials.search')
@endsection

@section('content')
    <a href="{{ url()->previous() !== url()->current() && str_contains(url()->previous(), '/ticket') ? url()->previous() : route('tickets.index') }}" class="back-link">
        <x-icon name="arrow-left" :size="16" /> Tickets
    </a>

    <div class="ticket-layout">
        <article class="ticket-detail">
            <header class="ticket-header">
                <div class="ticket-header-pills">
                    <span class="ticket-id">#{{ $ticket->id }}</span>
                    <x-status-pill :status="$ticket->status" />
                    <x-priority-pill :priority="$ticket->priority" />
                    <x-due-badge :ticket="$ticket" />
                </div>
                <h2 class="ticket-title">{{ $ticket->subject }}</h2>
                <p class="page-sub">
                    Opened by <strong>{{ $ticket->requester->name }}</strong>
                    <time datetime="{{ $ticket->created_at->toIso8601String() }}" title="{{ $ticket->created_at->format('j M Y, H:i') }}">{{ $ticket->created_at->diffForHumans() }}</time>
                    in {{ $ticket->categoryLabel() }}
                </p>
            </header>

            @if ($ticket->duplicateOf)
                <div class="duplicate-banner" role="note">
                    <x-icon name="copy" :size="18" />
                    <span>
                        Closed as a duplicate of
                        @if ($ticket->duplicateOf->isVisibleTo($me))
                            <a href="{{ route('tickets.show', $ticket->duplicateOf) }}"><strong>#{{ $ticket->duplicateOf->id }}</strong> {{ $ticket->duplicateOf->subject }}</a>.
                        @else
                            <strong>#{{ $ticket->duplicateOf->id }}</strong>.
                        @endif
                        Follow that ticket for updates.
                    </span>
                    @can('tickets.edit')
                        <form method="POST" action="{{ route('tickets.duplicate.destroy', $ticket) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-btn">Not a duplicate</button>
                        </form>
                    @endcan
                </div>
            @endif

            <div class="card ticket-description">
                <div class="comment-head">
                    <span class="avatar-initials avatar-sm">{{ $ticket->requester->initials() }}</span>
                    <strong>{{ $ticket->requester->name }}</strong>
                    <span class="muted">{{ $ticket->created_at->format('j M Y, H:i') }}</span>
                </div>
                <div class="prose">{!! nl2br(e($ticket->description)) !!}</div>
            </div>

            <x-attachments type="ticket" :id="$ticket->id" photos />

            <h3 class="sub-title">Activity</h3>
            <ol class="timeline">
                @foreach ($ticket->activities as $activity)
                    @continue($activity->type === 'created')
                    <li @class(['timeline-item', 'is-comment' => $activity->isWritten()]) @if ($loop->last) id="latest" @elseif ($activity->isWritten()) id="reply-{{ $activity->id }}" @endif>
                        @if ($activity->isWritten())
                            <div @class(['card', 'comment', 'is-note' => $activity->type === 'note'])>
                                <div class="comment-head">
                                    <span class="avatar-initials avatar-sm">{{ $activity->user?->initials() ?? '?' }}</span>
                                    <strong>{{ $activity->user?->name ?? 'Someone' }}</strong>
                                    @if ($activity->type === 'note')
                                        <span class="note-badge" title="Only people who edit tickets see this">Internal note</span>
                                    @endif
                                    <time class="muted" datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('j M Y, H:i') }}">{{ $activity->created_at->diffForHumans() }}</time>
                                    @if ($activity->edited_at)
                                        <span class="muted small" title="Edited {{ $activity->edited_at->format('j M Y, H:i') }}">(edited)</span>
                                    @endif
                                </div>
                                <div class="prose">{!! $activity->bodyHtml($mentionNames) !!}</div>
                                @if ($activity->isEditableBy($me))
                                    <details class="edit-reply">
                                        <summary class="link-btn">Edit</summary>
                                        <form method="POST" action="{{ route('tickets.comment.update', [$ticket, $activity]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <label class="sr-only" for="edit-{{ $activity->id }}">Change your {{ $activity->type === 'note' ? 'note' : 'reply' }}</label>
                                            <textarea id="edit-{{ $activity->id }}" name="body" rows="3" required maxlength="10000">{{ $activity->body }}</textarea>
                                            <button type="submit" class="btn">Save</button>
                                            <span class="muted small">You can change it for {{ \App\Models\Ticket::REPLY_EDIT_MINUTES }} minutes after posting.</span>
                                        </form>
                                    </details>
                                @endif
                                @if ($replyFiles->has((string) $activity->id))
                                    <p class="reply-files">
                                        @foreach ($replyFiles[(string) $activity->id] as $file)
                                            <a href="{{ route('files.preview', $file) }}"><x-icon name="list-checks" :size="14" /> {{ $file->name }}</a>
                                        @endforeach
                                    </p>
                                @endif
                            </div>
                        @else
                            <p class="event">
                                <x-icon name="clock" :size="14" />
                                <span><strong>{{ $activity->actorName() }}</strong> {{ $activity->summary() }}</span>
                                <time class="muted" datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('j M Y, H:i') }}">{{ $activity->created_at->diffForHumans() }}</time>
                            </p>
                        @endif
                    </li>
                @endforeach
            </ol>

            @can('tickets.reply')
            <form method="POST" action="{{ route('tickets.comment', $ticket) }}" class="card reply" enctype="multipart/form-data">
                @csrf
                <label for="reply-body" class="reply-label">
                    <span class="avatar-initials avatar-sm">{{ $me->initials() }}</span> Reply as {{ $me->name }}
                </label>
                <div class="reply-tools">
                    @if ($savedReplies->isNotEmpty())
                        <label class="field-inline">
                            <span>Insert saved reply</span>
                            <select data-insert-reply="reply-body">
                                <option value="">Choose…</option>
                                @foreach ($savedReplies as $savedReply)
                                    <option value="{{ $savedReply->id }}" data-body="{{ $savedReply->bodyFor($ticket, $me) }}">{{ $savedReply->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <a href="{{ route('tickets.replies.index') }}" class="link-btn">{{ $savedReplies->isEmpty() ? 'Save replies you use often' : 'Manage saved replies' }}</a>
                </div>
                <textarea id="reply-body" name="body" rows="4" required placeholder="Write a reply…" @error('body') aria-invalid="true" @enderror>{{ old('body') }}</textarea>
                @error('body') <p class="field-error">{{ $message }}</p> @enderror
                <p class="muted reply-hint">Type <code>@username</code> to bring someone in: they follow the ticket and get an email.</p>
                <label class="file-picker">
                    <span class="muted">Attach files</span>
                    <input type="file" name="files[]" multiple>
                </label>
                @error('files') <p class="field-error">{{ $message }}</p> @enderror
                @error('files.*') <p class="field-error">{{ $message }}</p> @enderror
                <div class="reply-actions">
                    @can('tickets.edit')
                    <label class="field-inline internal-toggle" title="Only people who edit tickets see an internal note. Nobody else is emailed, except people you @mention who edit tickets.">
                        <input type="checkbox" name="internal" value="1" @checked(old('internal'))>
                        <span>Internal note</span>
                    </label>
                    <label class="field-inline">
                        <span>and set status to</span>
                        <select name="status">
                            <option value="">Keep {{ $ticket->status->label() }}</option>
                            @foreach (\App\Enums\TicketStatus::cases() as $case)
                                @continue($case === $ticket->status)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endcan
                    <button type="submit" class="btn btn-primary"><x-icon name="message" :size="16" /> Post reply</button>
                </div>
            </form>
            @endcan
        </article>

        <aside class="ticket-sidebar">
            @canany(['tickets.edit', 'tickets.assign'])
            <div class="card">
                <h3 class="sub-title">Details</h3>
                <form method="POST" action="{{ route('tickets.update', $ticket) }}" class="details-form">
                    @csrf
                    @method('PATCH')

                    @can('tickets.edit')
                    <label class="field">
                        <span>Status</span>
                        <select name="status">
                            @foreach (\App\Enums\TicketStatus::cases() as $case)
                                <option value="{{ $case->value }}" @selected($ticket->status === $case)>{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="field">
                        <span>Priority</span>
                        <select name="priority">
                            @foreach (\App\Enums\TicketPriority::cases() as $case)
                                <option value="{{ $case->value }}" @selected($ticket->priority === $case)>{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endcan

                    @can('tickets.assign')
                    <label class="field">
                        <span>Assignee</span>
                        <select name="assignee_id">
                            <option value="">Unassigned</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected($ticket->assignee_id === $user->id)>{{ $user->name }}@if ($workload[$user->id] ?? 0) ({{ $workload[$user->id] }} active)@endif</option>
                            @endforeach
                        </select>
                    </label>
                    @endcan

                    @can('tickets.edit')
                    <label class="field">
                        <span>Category</span>
                        <select name="category">
                            @foreach (\App\Models\Ticket::CATEGORIES as $value => $label)
                                <option value="{{ $value }}" @selected($ticket->category === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>

                    <label class="field">
                        <span>Due date</span>
                        <input type="date" name="due_on" value="{{ old('due_on', $ticket->due_on?->toDateString()) }}" @error('due_on') aria-invalid="true" @enderror>
                        @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>

                    <label class="field">
                        <span>Waiting until <span class="muted small">(Waiting only)</span></span>
                        <input type="date" name="waiting_until" min="{{ today()->addDay()->toDateString() }}" value="{{ old('waiting_until', $ticket->waiting_until?->toDateString()) }}" @error('waiting_until') aria-invalid="true" @enderror>
                        @error('waiting_until') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @endcan

                    <button type="submit" class="btn btn-block">Save changes</button>
                </form>
            </div>

            <div class="card quick-actions">
                @if ($ticket->assignee_id !== $me->id && $me->can('tickets.assign'))
                    <form method="POST" action="{{ route('tickets.update', $ticket) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="assignee_id" value="{{ $me->id }}">
                        <button type="submit" class="btn btn-block">Assign to me</button>
                    </form>
                @endif
                @can('tickets.edit')
                <form method="POST" action="{{ route('tickets.update', $ticket) }}">
                    @csrf @method('PATCH')
                    @if ($ticket->status->isActive())
                        <input type="hidden" name="status" value="resolved">
                        <button type="submit" class="btn btn-block btn-success"><x-icon name="check" :size="16" /> Mark resolved</button>
                    @else
                        <input type="hidden" name="status" value="open">
                        <button type="submit" class="btn btn-block"><x-icon name="rotate" :size="16" /> Reopen</button>
                    @endif
                </form>
                @endcan
                @if ($me->can('tickets.edit') && $ticket->duplicate_of_id === null && $duplicates->isEmpty())
                    <details class="mark-duplicate" @if ($errors->has('original')) open @endif>
                        <summary class="link-btn">Close as a duplicate…</summary>
                        <form method="POST" action="{{ route('tickets.duplicate', $ticket) }}" class="mark-duplicate-form">
                            @csrf
                            <label class="field">
                                <span>Duplicate of ticket</span>
                                <input type="text" name="original" inputmode="numeric" maxlength="20" required placeholder="#37941" value="{{ old('original') }}" @error('original') aria-invalid="true" @enderror>
                                @error('original') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn btn-block">Close as duplicate</button>
                        </form>
                    </details>
                @endif
            </div>
            @endcanany

            @can('tickets.edit')
                <div class="card time-card" id="time">
                    <h3 class="sub-title">Time spent <span class="time-total">{{ \App\Models\TicketTimeEntry::format((int) $timeEntries->sum('minutes')) }}</span></h3>
                    <form method="POST" action="{{ route('tickets.time.store', $ticket) }}" class="time-form">
                        @csrf
                        <label class="sr-only" for="time-spent">Time</label>
                        <input id="time-spent" type="text" name="time" maxlength="20" required placeholder="1h 30m" value="{{ old('time') }}" @error('time') aria-invalid="true" @enderror>
                        <label class="sr-only" for="time-note">Note</label>
                        <input id="time-note" type="text" name="note" maxlength="200" placeholder="What you did (optional)" value="{{ old('note') }}">
                        <button type="submit" class="btn">Log time</button>
                    </form>
                    @error('time') <p class="field-error">{{ $message }}</p> @enderror
                    @if ($timeEntries->isNotEmpty())
                        <ul class="time-entries">
                            @foreach ($timeEntries as $entry)
                                <li>
                                    <strong>{{ \App\Models\TicketTimeEntry::format($entry->minutes) }}</strong>
                                    <span class="muted">{{ $entry->user?->name ?? 'Someone' }} · <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->format('j M') }}</time></span>
                                    @if ($entry->note) <span class="time-note">{{ $entry->note }}</span> @endif
                                    @if ($entry->user_id === $me->id)
                                        <form method="POST" action="{{ route('tickets.time.destroy', [$ticket, $entry]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="view-chip-delete" aria-label="Remove {{ \App\Models\TicketTimeEntry::format($entry->minutes) }} logged {{ $entry->created_at->format('j M') }}" title="Remove"><x-icon name="x" :size="13" /></button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endcan

            @if ($related->isNotEmpty() || $me->can('tickets.edit'))
                <div class="card related-card">
                    <h3 class="sub-title">Related tickets</h3>
                    @if ($related->isNotEmpty())
                        <ul class="related-list">
                            @foreach ($related as $other)
                                <li>
                                    <a href="{{ route('tickets.show', $other) }}"><strong>#{{ $other->id }}</strong> {{ $other->subject }}</a>
                                    <x-status-pill :status="$other->status" />
                                    @can('tickets.edit')
                                        <form method="POST" action="{{ route('tickets.links.destroy', [$ticket, $other]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="view-chip-delete" aria-label="Remove the link to #{{ $other->id }}" title="Remove the link"><x-icon name="x" :size="13" /></button>
                                        </form>
                                    @endcan
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="muted small">None yet.</p>
                    @endif
                    @can('tickets.edit')
                        <form method="POST" action="{{ route('tickets.links.store', $ticket) }}" class="time-form">
                            @csrf
                            <label class="sr-only" for="related-ticket">Related ticket number</label>
                            <input id="related-ticket" type="text" name="related" inputmode="numeric" maxlength="20" required placeholder="#37941" value="{{ old('related') }}" @error('related') aria-invalid="true" @enderror>
                            <button type="submit" class="btn">Link</button>
                        </form>
                        @error('related') <p class="field-error">{{ $message }}</p> @enderror
                    @endcan
                </div>
            @endif

            @if ($canRate || ($ticket->satisfaction && ($me->can('tickets.edit') || $ticket->requester_id === $me->id)))
                <div class="card rating-card" id="rating">
                    <h3 class="sub-title">How was the help?</h3>
                    @if ($ticket->satisfaction)
                        <p>
                            <span @class(['rating-pill', 'is-good' => $ticket->satisfaction === 'good', 'is-poor' => $ticket->satisfaction === 'poor'])>{{ $ticket->satisfactionLabel() }}</span>
                            <span class="muted small">{{ $ticket->requester_id === $me->id ? 'You rated it' : ($ticket->requester?->name ?? 'The requester').' rated it' }} {{ $ticket->rated_at?->diffForHumans() }}</span>
                        </p>
                        @if ($ticket->satisfaction_note)
                            <p class="small">“{{ $ticket->satisfaction_note }}”</p>
                        @endif
                    @endif
                    @if ($canRate)
                        <form method="POST" action="{{ route('tickets.rate', $ticket) }}" class="rating-form">
                            @csrf
                            <fieldset>
                                <legend class="muted small">{{ $ticket->satisfaction ? 'Change your rating' : 'Tell the team how they did' }}</legend>
                                @foreach (\App\Models\Ticket::SATISFACTION as $value => $label)
                                    <label class="field-inline"><input type="radio" name="satisfaction" value="{{ $value }}" required @checked(old('satisfaction', $ticket->satisfaction) === $value)> {{ $label }}</label>
                                @endforeach
                            </fieldset>
                            <label class="sr-only" for="satisfaction-note">Comment</label>
                            <input id="satisfaction-note" type="text" name="satisfaction_note" maxlength="500" placeholder="Anything to add? (optional)" value="{{ old('satisfaction_note', $ticket->satisfaction_note) }}">
                            @error('satisfaction') <p class="field-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn-block">Send rating</button>
                        </form>
                    @endif
                </div>
            @endif

            <div class="card follow-card">
                <form method="POST" action="{{ route($following ? 'tickets.unfollow' : 'tickets.follow', $ticket) }}">
                    @csrf
                    @if ($following)
                        @method('DELETE')
                        <button type="submit" class="btn btn-block" aria-pressed="true"><x-icon name="star" :size="16" class="is-filled" /> Following</button>
                    @else
                        <button type="submit" class="btn btn-block" aria-pressed="false"><x-icon name="star" :size="16" /> Follow</button>
                    @endif
                </form>
                <p class="muted follow-note">
                    @if ($following)
                        You get an email when someone replies or changes the status.
                    @else
                        Get an email when someone replies or changes the status.
                    @endif
                    @if ($followerCount)
                        {{ $followerCount }} {{ str('person')->plural($followerCount) }} following.
                    @endif
                </p>
            </div>

            <dl class="card facts">
                <div><dt>Requester</dt><dd>{{ $ticket->requester->name }}</dd></div>
                <div><dt>Created</dt><dd>{{ $ticket->created_at->format('j M Y, H:i') }}</dd></div>
                @if ($ticket->due_on)
                    <div><dt>Due</dt><dd>{{ $ticket->due_on->format('j M Y') }}</dd></div>
                @endif
                <div><dt>First reply</dt><dd>{{ $ticket->first_replied_at ? $ticket->first_replied_at->diffForHumans($ticket->created_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]).' after opening' : 'None yet' }}</dd></div>
                @foreach (['Reply target' => [$ticket->respond_by, \App\Support\TicketTargets::respondState($ticket)], 'Resolve target' => [$ticket->resolve_by, \App\Support\TicketTargets::resolveState($ticket)]] as $targetLabel => [$targetTime, $targetState])
                    @if ($targetTime)
                        <div><dt>{{ $targetLabel }}</dt><dd>{{ $targetTime->format('j M, H:i') }} @if ($targetState)<span class="target-state is-{{ $targetState }}">{{ \App\Support\TicketTargets::STATES[$targetState] }}</span>@endif</dd></div>
                    @endif
                @endforeach
                @if ($ticket->waiting_until)
                    <div><dt>Waiting until</dt><dd>{{ $ticket->waiting_until->format('j M Y') }}</dd></div>
                @endif
                <div><dt>Last update</dt><dd>{{ $ticket->updated_at->diffForHumans() }}</dd></div>
                @if ($duplicates->isNotEmpty())
                    <div>
                        <dt>Duplicates</dt>
                        <dd class="duplicate-list">
                            @foreach ($duplicates as $duplicate)
                                <a href="{{ route('tickets.show', $duplicate) }}" title="{{ $duplicate->subject }}">#{{ $duplicate->id }}</a>
                            @endforeach
                        </dd>
                    </div>
                @endif
                @if ($ticket->resolved_at)
                    <div><dt>{{ $ticket->status->label() }}</dt><dd>{{ $ticket->resolved_at->format('j M Y, H:i') }}</dd></div>
                @endif
            </dl>

            @can('tickets.create')
                <a href="{{ route('tickets.create', ['subject' => $ticket->subject, 'category' => $ticket->category, 'priority' => $ticket->priority->value]) }}" class="link-btn similar-ticket">
                    <x-icon name="copy" :size="14" /> Open a similar ticket
                </a>
            @endcan
        </aside>
    </div>
@endsection
