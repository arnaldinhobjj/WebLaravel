@extends('layouts.app')

@section('title', 'Tickets')

@section('search')
    @include('tickets.partials.search')
@endsection

@php
    $tabs = ['active' => ['Active', $activeCount]];
    foreach (\App\Enums\TicketStatus::cases() as $case) {
        $tabs[$case->value] = [$case->label(), $counts[$case->value] ?? 0];
    }
    $tabs['all'] = ['All', $counts->sum()];
    $query = fn (array $changes) => array_filter(array_merge($filters, $changes), fn ($v) => $v !== null && $v !== '');
    $hasFilters = collect($filters)->except(['status', 'sort'])->filter()->isNotEmpty();
    $canEdit = $me->can('tickets.edit');
    $canAssign = $me->can('tickets.assign');
    $canBulk = $canEdit || $canAssign;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Tickets <x-icon name="ticket" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                @if (filter_var($filters['resolved_within'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]))
                    Resolved or closed in the last {{ (int) $filters['resolved_within'] }} days
                @elseif (($filters['assignee'] ?? null) === 'me')
                    Tickets assigned to you
                @elseif (($filters['requester'] ?? null) === 'me')
                    Tickets you opened
                @elseif (($filters['following'] ?? null) === 'me')
                    Tickets you follow
                @else
                    Requests from across Fort Vale
                @endif
            </p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('tickets.targets.edit') }}" class="btn" title="How soon tickets should be answered and resolved">Targets and assignment</a>
            <a href="{{ route('tickets.export', array_filter($filters, fn ($v) => $v !== null && $v !== '')) }}" class="btn" title="Download this list as a spreadsheet (CSV)"><x-icon name="download" :size="16" /> Export CSV</a>
            @can('tickets.create')
                <a href="{{ route('tickets.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New ticket</a>
            @endcan
        </div>
    </div>

    @php
        $currentFilters = array_filter($filters, fn ($v) => $v !== null && $v !== '');
        $followingActive = $currentFilters === ['following' => 'me'];
        $savedActive = $savedViews->first(fn ($view) => $view->matches($currentFilters));
    @endphp
    <div class="saved-views" aria-label="Saved ticket lists">
        <a href="{{ route('tickets.index', ['following' => 'me']) }}" @class(['view-chip', 'is-active' => $followingActive]) @if ($followingActive) aria-current="page" @endif>
            <x-icon name="star" :size="14" /> Following
        </a>
        @foreach ($savedViews as $view)
            <span @class(['view-chip', 'has-delete', 'is-active' => $savedActive?->is($view)])>
                <a href="{{ $view->url() }}" @if ($savedActive?->is($view)) aria-current="page" @endif>{{ $view->name }}</a>
                <form method="POST" action="{{ route('tickets.views.destroy', $view) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="view-chip-delete" aria-label="Delete the saved view {{ $view->name }}" title="Delete"><x-icon name="x" :size="13" /></button>
                </form>
            </span>
        @endforeach
        @if ($currentFilters !== [] && ! $savedActive && ! $followingActive && $savedViews->count() < \App\Models\SavedTicketView::MAX_PER_PERSON)
            <details class="save-view" @if ($errors->has('name')) open @endif>
                <summary class="link-btn"><x-icon name="plus" :size="14" /> Save this view</summary>
                <form method="POST" action="{{ route('tickets.views.store') }}" class="save-view-form">
                    @csrf
                    @foreach ($currentFilters as $key => $value)
                        <input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">
                    @endforeach
                    <label class="sr-only" for="saved-view-name">Name</label>
                    <input id="saved-view-name" type="text" name="name" maxlength="60" required placeholder="Name, e.g. Urgent IT" value="{{ old('name') }}" @error('name') aria-invalid="true" @enderror>
                    <button type="submit" class="btn">Save</button>
                </form>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </details>
        @endif
    </div>

    <nav class="tabs" aria-label="Filter by status">
        @foreach ($tabs as $key => [$label, $count])
            <a href="{{ route('tickets.index', $query(['status' => $key === 'active' ? null : $key])) }}"
               @class(['tab', 'is-active' => $status === $key]) @if ($status === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $count }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('tickets.index') }}" class="filters" data-auto-submit>
        @foreach (['q', 'status', 'requester', 'following', 'resolved_within'] as $keep)
            @if (! empty($filters[$keep]))
                <input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] }}">
            @endif
        @endforeach

        <label class="field-inline">
            <span>Priority</span>
            <select name="priority">
                <option value="">Any</option>
                @foreach (\App\Enums\TicketPriority::cases() as $priority)
                    <option value="{{ $priority->value }}" @selected(($filters['priority'] ?? '') === $priority->value)>{{ $priority->label() }}</option>
                @endforeach
            </select>
        </label>

        <label class="field-inline">
            <span>Category</span>
            <select name="category">
                <option value="">Any</option>
                @foreach (\App\Models\Ticket::CATEGORIES as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <label class="field-inline">
            <span>Assignee</span>
            <select name="assignee">
                <option value="">Anyone</option>
                <option value="me" @selected(($filters['assignee'] ?? '') === 'me')>Me</option>
                <option value="unassigned" @selected(($filters['assignee'] ?? '') === 'unassigned')>Unassigned</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}" @selected(($filters['assignee'] ?? '') === (string) $user->id)>{{ $user->name }}</option>
                @endforeach
            </select>
        </label>

        <label class="field-inline">
            <span>Due</span>
            <select name="due">
                <option value="">Any time</option>
                <option value="overdue" @selected(($filters['due'] ?? '') === 'overdue')>Overdue</option>
                <option value="today" @selected(($filters['due'] ?? '') === 'today')>Due today</option>
                <option value="week" @selected(($filters['due'] ?? '') === 'week')>Due in 7 days</option>
                <option value="none" @selected(($filters['due'] ?? '') === 'none')>No due date</option>
            </select>
        </label>

        <label class="field-inline">
            <span>Replies</span>
            <select name="replied">
                <option value="">Any</option>
                <option value="none" @selected(($filters['replied'] ?? '') === 'none')>No reply yet</option>
            </select>
        </label>

        <label class="field-inline">
            <span>Targets</span>
            <select name="targets">
                <option value="">Any</option>
                <option value="overdue" @selected(($filters['targets'] ?? '') === 'overdue')>Missed a target</option>
            </select>
        </label>

        <label class="field-inline">
            <span>Sort</span>
            <select name="sort">
                <option value="updated" @selected(($filters['sort'] ?? 'updated') === 'updated')>Recently updated</option>
                <option value="priority" @selected(($filters['sort'] ?? '') === 'priority')>Priority</option>
                <option value="due" @selected(($filters['sort'] ?? '') === 'due')>Due date</option>
                <option value="newest" @selected(($filters['sort'] ?? '') === 'newest')>Newest</option>
                <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest</option>
            </select>
        </label>

        <noscript><button type="submit" class="btn">Apply</button></noscript>

        @if ($hasFilters)
            <a href="{{ route('tickets.index', array_filter(['status' => $filters['status'] ?? null])) }}" class="link-btn">Clear filters</a>
        @endif
    </form>

    @if ($tickets->isEmpty())
        <div class="empty-state">
            <x-icon name="inbox" :size="40" />
            <p><strong>No tickets here.</strong></p>
            <p>{{ $hasFilters ? 'Try changing or clearing the filters.' : 'Nothing in this list right now.' }}</p>
        </div>
    @else
        @if ($canBulk)
            <form method="POST" action="{{ route('tickets.bulk') }}" id="bulk-tickets" class="bulk-bar" data-bulk>
                @csrf
                @method('PATCH')
                <span class="bulk-count" data-bulk-count aria-live="polite">Select tickets to change several at once</span>
                @if ($canEdit)
                    <label class="field-inline">
                        <span>Status</span>
                        <select name="status">
                            <option value="">Keep</option>
                            @foreach (\App\Enums\TicketStatus::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field-inline">
                        <span>Priority</span>
                        <select name="priority">
                            <option value="">Keep</option>
                            @foreach (\App\Enums\TicketPriority::cases() as $case)
                                <option value="{{ $case->value }}">{{ $case->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if ($canAssign)
                    <label class="field-inline">
                        <span>Assignee</span>
                        <select name="assignee">
                            <option value="">Keep</option>
                            <option value="none">Unassigned</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <button type="submit" class="btn" data-bulk-submit>Apply to selected</button>
            </form>
            @if ($errors->hasAny(['bulk', 'tickets', 'status', 'priority', 'assignee']))
                <p class="field-error">{{ $errors->first('bulk') ?: $errors->first('tickets') ?: $errors->first('status') ?: $errors->first('priority') ?: $errors->first('assignee') }}</p>
            @endif
        @endif

        <div @class(['ticket-table', 'is-selectable' => $canBulk]) role="table" aria-label="Tickets">
            <div class="ticket-row ticket-row-head" role="row">
                @if ($canBulk)
                    <span role="columnheader" class="cell-select"><input type="checkbox" data-bulk-all aria-label="Select every ticket on this page"></span>
                @endif
                <span role="columnheader">Ticket</span>
                <span role="columnheader">Requester</span>
                <span role="columnheader">Assignee</span>
                <span role="columnheader">Priority</span>
                <span role="columnheader">Status</span>
                <span role="columnheader">Updated</span>
            </div>
            @foreach ($tickets as $ticket)
                <div class="ticket-row" role="row">
                    @if ($canBulk)
                        <span role="cell" class="cell-select"><input type="checkbox" name="tickets[]" value="{{ $ticket->id }}" form="bulk-tickets" data-bulk-item aria-label="Select #{{ $ticket->id }}"></span>
                    @endif
                    <span class="ticket-main" role="cell">
                        <span class="ticket-id">#{{ $ticket->id }}</span>
                        <a href="{{ route('tickets.show', $ticket) }}" class="ticket-subject ticket-link">{{ $ticket->subject }}</a>
                        <span class="ticket-meta">
                            {{ $ticket->categoryLabel() }}
                            @if ($ticket->comments_count)
                                · <x-icon name="message" :size="13" class="inline-icon" /> {{ $ticket->comments_count }}
                            @endif
                            @if ($ticket->due_on)
                                · <x-due-badge :ticket="$ticket" />
                            @endif
                            @php($targetState = $ticket->status->isActive() ? collect([\App\Support\TicketTargets::respondState($ticket), \App\Support\TicketTargets::resolveState($ticket)])->first(fn ($state) => in_array($state, ['overdue', 'due_soon'], true)) : null)
                            @if ($targetState)
                                · <span class="due-badge {{ $targetState === 'overdue' ? 'is-overdue' : 'is-due-today' }}">{{ $targetState === 'overdue' ? 'Target missed' : 'Target due soon' }}</span>
                            @endif
                        </span>
                    </span>
                    <span role="cell" class="cell-person" data-label="Requester">{{ $ticket->requester->name }}</span>
                    <span role="cell" class="cell-person" data-label="Assignee">
                        @if ($ticket->assignee)
                            <span class="avatar-initials avatar-sm">{{ $ticket->assignee->initials() }}</span> {{ $ticket->assignee->name }}
                        @else
                            <span class="muted">Unassigned</span>
                        @endif
                    </span>
                    <span role="cell"><x-priority-pill :priority="$ticket->priority" /></span>
                    <span role="cell"><x-status-pill :status="$ticket->status" /></span>
                    <span role="cell" class="muted cell-time"><time datetime="{{ $ticket->updated_at->toIso8601String() }}" title="{{ $ticket->updated_at->format('j M Y, H:i') }}">{{ $ticket->updated_at->diffForHumans(short: true) }}</time></span>
                </div>
            @endforeach
        </div>

        {{ $tickets->links() }}
    @endif
@endsection
