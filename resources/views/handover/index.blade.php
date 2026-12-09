@extends('layouts.app')

@section('title', 'Shift handover')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Shift handover <x-icon name="message" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Leave a note for the next shift at the end of yours. Anything that needs following up stays at the top until someone resolves it.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($followUps->isNotEmpty())
                <h3 class="sub-title">Open follow-ups</h3>
                <div class="card handover-follow-ups">
                    <ul class="plain-list">
                        @foreach ($followUps as $note)
                            <li>
                                <div>
                                    <strong>{{ $note->follow_up }}</strong>
                                    <br><small class="muted">{{ $note->shiftLabel() }} shift, {{ $note->written_at->format('D j M') }} · {{ $note->user?->name ?? 'Someone' }}</small>
                                </div>
                                @can('handover.create')
                                    <form method="POST" action="{{ route('handover.resolve', $note) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm">Resolved</button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <h3 class="sub-title">Notes</h3>
            @forelse ($notes as $note)
                <article class="card handover-note" id="note-{{ $note->id }}">
                    <header class="handover-head">
                        <div>
                            <strong>{{ $note->shiftLabel() }} shift</strong> · {{ $note->written_at->format('D j M, H:i') }}
                            <span class="muted">· {{ $note->user?->name ?? 'Someone' }}</span>
                        </div>
                        @if ($note->acknowledged_at)
                            <span class="muted small">Read by {{ $note->acknowledgedBy?->name ?? 'someone' }}, {{ $note->acknowledged_at->format('H:i') }}</span>
                        @elseif (auth()->user()->can('handover.create') && $note->user_id !== auth()->id())
                            <form method="POST" action="{{ route('handover.acknowledge', $note) }}">
                                @csrf
                                <button type="submit" class="link-btn small">Mark as read</button>
                            </form>
                        @else
                            <span class="pill status-waiting">Not read yet</span>
                        @endif
                    </header>
                    <p class="handover-body">{{ $note->body }}</p>
                    @if ($note->follow_up)
                        <p class="handover-follow-up">
                            <x-icon name="alert-triangle" :size="14" /> {{ $note->follow_up }}
                            @if ($note->resolved_at)
                                <span class="pill pill-pass">Resolved</span> <small class="muted">by {{ $note->resolvedBy?->name ?? 'someone' }}, {{ $note->resolved_at->format('D j M') }}</small>
                            @endif
                        </p>
                    @endif
                </article>
            @empty
                <div class="empty-state">
                    <x-icon name="message" :size="28" />
                    <p><strong>No handover notes yet.</strong></p>
                </div>
            @endforelse
            {{ $notes->links() }}
        </div>

        @can('handover.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('handover.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Leave a note</h3>
                    <label class="field">
                        <span>Shift</span>
                        <select name="shift" required>
                            @foreach (\App\Models\HandoverNote::SHIFTS as $value => $label)
                                <option value="{{ $value }}" @selected(old('shift', $currentShift) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>How it went</span>
                        <textarea name="body" rows="6" maxlength="2000" required placeholder="What happened, what is still running, anything the next shift should know" @error('body') aria-invalid="true" @enderror>{{ old('body') }}</textarea>
                        @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Needs following up <small class="muted">(optional)</small></span>
                        <input type="text" name="follow_up" maxlength="300" value="{{ old('follow_up') }}" placeholder="e.g. Chiller alarm keeps tripping, engineer booked for 10:00">
                    </label>
                    <button type="submit" class="btn btn-primary">Leave note</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
