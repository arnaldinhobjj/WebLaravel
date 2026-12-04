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

            <x-attachments type="ticket" :id="$ticket->id" />

            <h3 class="sub-title">Activity</h3>
            <ol class="timeline">
                @foreach ($ticket->activities as $activity)
                    @continue($activity->type === 'created')
                    <li @class(['timeline-item', 'is-comment' => $activity->type === 'comment']) @if ($loop->last) id="latest" @elseif ($activity->type === 'comment') id="reply-{{ $activity->id }}" @endif>
                        @if ($activity->type === 'comment')
                            <div class="card comment">
                                <div class="comment-head">
                                    <span class="avatar-initials avatar-sm">{{ $activity->user?->initials() ?? '?' }}</span>
                                    <strong>{{ $activity->user?->name ?? 'Someone' }}</strong>
                                    <time class="muted" datetime="{{ $activity->created_at->toIso8601String() }}" title="{{ $activity->created_at->format('j M Y, H:i') }}">{{ $activity->created_at->diffForHumans() }}</time>
                                </div>
                                <div class="prose">{!! $activity->bodyHtml($mentionNames) !!}</div>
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
                                <span><strong>{{ $activity->user?->name ?? 'Someone' }}</strong> {{ $activity->summary() }}</span>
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
                                <option value="{{ $user->id }}" @selected($ticket->assignee_id === $user->id)>{{ $user->name }}</option>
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
        </aside>
    </div>
@endsection
