@extends('layouts.app')

@section('title', $report->reference)

@section('content')
    <a href="{{ route('whistleblowing.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Whistleblowing</a>

    @if (session('whistleblowing_code'))
        <p class="notice notice-warning" role="alert">
            <strong>Write these down now: they won’t be shown again and nobody can recover them.</strong>
            Reference <strong>{{ $report->reference }}</strong>, code <strong>{{ session('whistleblowing_code') }}</strong>. Use them on <em>Follow up an anonymous report</em> to read replies and add more.
        </p>
    @endif

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $report->reference }}: {{ $report->summary }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => ! $report->isClosed(), 'status-closed' => $report->isClosed()])>{{ $report->statusLabel() }}</span>
                @if ($handles && ! $asReporter && $report->status === 'received')
                    <span @class(['due-badge', 'is-overdue' => $report->isAcknowledgementLate()])>acknowledge by {{ $report->acknowledgeBy()->format('j M') }}</span>
                @elseif ($handles && ! $asReporter && $report->status === 'investigating')
                    <span @class(['due-badge', 'is-overdue' => $report->isFeedbackLate()])>feedback by {{ $report->feedbackBy()->format('j M') }}</span>
                @endif
            </p>
        </div>
    </div>

    @php($acts = $handles && ! $asReporter && ! $report->isClosed())
    <div @class(['ticket-layout' => $acts])>
        <div>
            <dl class="facts card">
                <dt>About</dt><dd>{{ $report->categoryLabel() }}</dd>
                <dt>Raised</dt><dd>{{ $report->created_at->format('j M Y') }}@unless ($asReporter) by {{ $report->anonymous ? 'someone anonymous' : ($report->reporter?->name ?? 'someone who has since left') }}@endunless</dd>
                <dt>Details</dt><dd>{!! nl2br(e($report->details)) !!}</dd>
                @if ($report->acknowledged_at) <dt>Acknowledged</dt><dd>{{ $report->acknowledged_at->format('j M Y') }}@unless ($asReporter)@if ($report->handler) by {{ $report->handler->name }}@endif @endunless</dd> @endif
                @if ($report->isClosed()) <dt>Feedback</dt><dd>{!! nl2br(e($report->outcome)) !!}</dd> @endif
            </dl>

            <h3 class="sub-title">Messages</h3>
            @forelse ($messages as $entry)
                <div class="card">
                    <p class="muted small">{{ $entry->from_reporter ? ($asReporter ? 'You' : 'The person who raised it') : ($asReporter ? 'Whoever is looking into it' : ($entry->user?->name ?? 'A handler')) }} · {{ $entry->created_at->format('j M Y, H:i') }}</p>
                    <p>{!! nl2br(e($entry->body)) !!}</p>
                </div>
            @empty
                <div class="empty-state"><p>No messages yet.</p></div>
            @endforelse

            @unless ($report->isClosed())
                <form method="POST" action="{{ route('whistleblowing.message', $report) }}" class="card">
                    @csrf
                    <label class="field">
                        <span>{{ $asReporter ? 'Add something or answer a question' : 'Ask or tell the person who raised it' }}</span>
                        <textarea name="body" rows="3" required maxlength="3000" @error('body', 'message') aria-invalid="true" @enderror>{{ old('body') }}</textarea>
                        @error('body', 'message') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-sm">Send</button>
                </form>
            @endunless
        </div>

        @if ($acts)
            <aside class="ticket-sidebar">
                @if ($report->status === 'received')
                    <form method="POST" action="{{ route('whistleblowing.acknowledge', $report) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Acknowledge</h3>
                        <p class="muted small">You become its handler. The person who raised it sees it’s being looked into.</p>
                        <button type="submit" class="btn btn-primary btn-sm">Acknowledge and handle it</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('whistleblowing.close', $report) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Close with feedback</h3>
                        <label class="field">
                            <span>What was found and done, as far as you can say</span>
                            <textarea name="outcome" rows="4" maxlength="5000" @error('outcome', 'close') aria-invalid="true" @enderror>{{ old('outcome') }}</textarea>
                            @error('outcome', 'close') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">Close</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
