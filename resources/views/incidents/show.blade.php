@extends('layouts.app')

@section('title', "Incident #{$incident->id}")

@section('content')
    <a href="{{ route('incidents.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Incidents</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">#{{ $incident->id }} {{ $incident->title }}</h2>
            <p class="page-sub">
                {{ $incident->typeLabel() }} · @include('incidents._severity') ·
                <span @class(['pill', 'status-open' => $incident->status === 'open', 'status-in_progress' => $incident->status === 'investigating', 'status-closed' => $incident->isClosed()])>{{ $incident->statusLabel() }}</span>
            </p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card ticket-description">
                <div class="comment-head">
                    <span class="avatar-initials avatar-sm">{{ $incident->reporter?->initials() ?? '?' }}</span>
                    <strong>{{ $incident->reporter?->name ?? 'Someone' }}</strong>
                    <span class="muted">reported {{ $incident->created_at->format('j M Y, H:i') }}</span>
                </div>
                <dl class="profile-facts">
                    <dt>When</dt><dd>{{ $incident->occurred_at->format('l j F Y, H:i') }}</dd>
                    <dt>Where</dt><dd>{{ collect([$incident->building?->label(), $incident->location])->filter()->implode(' · ') ?: '—' }}</dd>
                </dl>
                <div class="prose">{!! nl2br(e($incident->description)) !!}</div>
            </div>

            @if ($incident->outcome)
                <div class="card incident-outcome">
                    <h3 class="sub-title">Outcome</h3>
                    <div class="prose">{!! nl2br(e($incident->outcome)) !!}</div>
                </div>
            @endif

            @include('incidents._riddor')
            @include('incidents._root-cause')

            <x-attachments type="incident" :id="$incident->id" title="Photos and files" photos />

            @include('corrective-actions._section', ['actions' => $incident->correctiveActions, 'canManage' => $canInvestigate, 'storeUrl' => route('incidents.actions.store', $incident), 'people' => $investigators])

            <h3 class="sub-title" id="timeline">Timeline</h3>
            @if ($incident->notes->isEmpty())
                <p class="muted">Nothing yet.</p>
            @else
                <ol class="timeline">
                    @foreach ($incident->notes as $note)
                        <li @class(['timeline-item', 'is-comment' => $note->body !== null])>
                            @if ($note->body !== null)
                                <div class="card comment">
                                    <div class="comment-head">
                                        <span class="avatar-initials avatar-sm">{{ $note->user?->initials() ?? '?' }}</span>
                                        <strong>{{ $note->user?->name ?? 'Someone' }}</strong>
                                        <time class="muted" datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('j M Y, H:i') }}">{{ $note->created_at->diffForHumans() }}</time>
                                    </div>
                                    <div class="prose">{!! nl2br(e($note->body)) !!}</div>
                                </div>
                            @else
                                <p class="event">
                                    <x-icon name="clock" :size="14" />
                                    <span><strong>{{ $note->user?->name ?? 'Someone' }}</strong> {{ $note->change }}</span>
                                    <time class="muted" datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('j M Y, H:i') }}">{{ $note->created_at->diffForHumans() }}</time>
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($canInvestigate || $incident->reported_by_id === $me->id)
                <form method="POST" action="{{ route('incidents.notes.store', $incident) }}" class="card reply">
                    @csrf
                    <label for="note-body" class="reply-label"><span class="avatar-initials avatar-sm">{{ $me->initials() }}</span> Add a note</label>
                    <textarea id="note-body" name="body" rows="4" required placeholder="{{ $canInvestigate ? 'Findings, actions taken, who you spoke to…' : 'Anything to add to your report…' }}">{{ old('body') }}</textarea>
                    @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="reply-actions">
                        <button type="submit" class="btn btn-primary"><x-icon name="message" :size="16" /> Add note</button>
                    </div>
                </form>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($canInvestigate)
                <div class="card">
                    <h3 class="sub-title">Investigation</h3>
                    <form method="POST" action="{{ route('incidents.update', $incident) }}" class="details-form">
                        @csrf
                        @method('PATCH')
                        <label class="field">
                            <span>Status</span>
                            <select name="status">
                                @foreach (\App\Models\Incident::STATUSES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', $incident->status) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Severity</span>
                            <select name="severity">
                                @foreach (\App\Models\Incident::SEVERITIES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('severity', $incident->severity) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Investigator</span>
                            <select name="owner_id">
                                <option value="">Nobody yet</option>
                                @foreach ($investigators as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('owner_id', $incident->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Outcome <small>(needed to close)</small></span>
                            <textarea name="outcome" rows="5" placeholder="Root cause and what was done so it doesn’t happen again." @error('outcome') aria-invalid="true" @enderror>{{ old('outcome', $incident->outcome) }}</textarea>
                            @error('outcome') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </form>
                </div>
            @else
                <div class="card">
                    <h3 class="sub-title">Investigation</h3>
                    <dl class="profile-facts">
                        <dt>Investigator</dt><dd>{{ $incident->owner?->name ?? 'Not assigned yet' }}</dd>
                        @if ($incident->closed_at)
                            <dt>Closed</dt><dd>{{ $incident->closed_at->format('j M Y') }}</dd>
                        @endif
                    </dl>
                </div>
            @endif
            @if ($canInvestigate)
                @can('work_orders.create')
                    <p><a href="{{ route('work-orders.create', ['incident' => $incident->id]) }}" class="btn"><x-icon name="wrench" :size="16" /> Raise a work order</a></p>
                @endcan
            @endif
        </aside>
    </div>
@endsection
