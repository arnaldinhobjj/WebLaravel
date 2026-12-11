@extends('layouts.app')

@section('title', $event->title)

@section('content')
    <a href="{{ route('events.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Events</a>

    @php
        $going = $event->signups->where('status', 'going');
        $waiting = $event->signups->where('status', 'waitlist');
    @endphp

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $event->title }}</h2>
            <p class="page-sub">{{ $event->when() }}@if ($event->location) · {{ $event->location }}@endif</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('events.calendar', $event) }}" class="btn">Add to calendar</a>
            @if ($mayManage && ! $event->cancelled_at)
                <a href="{{ route('events.edit', $event) }}" class="btn">Edit</a>
            @endif
        </div>
    </div>

    @if ($event->cancelled_at)
        <p class="notice">This event was cancelled on {{ $event->cancelled_at->format('j M Y') }}.</p>
    @endif

    <div class="ticket-layout">
        <div>
            @if ($event->description)
                <div class="card prose">{!! nl2br(e($event->description)) !!}</div>
            @endif

            <h3 class="sub-title" id="going">Going ({{ $going->count() }}{{ $event->capacity ? ' of '.$event->capacity : '' }})</h3>
            @if ($going->isEmpty())
                <p class="muted">Nobody yet.</p>
            @elseif ($mayManage)
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Who</th>@if ($event->ask)<th>{{ $event->ask }}</th>@endif<th>Signed up</th></tr></thead>
                        <tbody>
                            @foreach ($going as $signup)
                                <tr>
                                    <td>{{ $signup->user?->name ?? 'Someone who has left' }}</td>
                                    @if ($event->ask)<td class="wide-cell">{{ $signup->answer ?? '—' }}</td>@endif
                                    <td class="nowrap">{{ $signup->created_at->format('j M H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <ul class="plain-list">
                    @foreach ($going as $signup)
                        <li>{{ $signup->user?->name ?? 'Someone who has left' }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($waiting->isNotEmpty())
                <h3 class="sub-title" id="waiting">Waiting list ({{ $waiting->count() }})</h3>
                <ol class="plain-list">
                    @foreach ($waiting as $signup)
                        <li>{{ $signup->user?->name ?? 'Someone who has left' }}@if ($mayManage && $event->ask && $signup->answer) <span class="muted small">· {{ $signup->answer }}</span>@endif</li>
                    @endforeach
                </ol>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">You</h3>
                @if ($event->cancelled_at)
                    <p class="muted">Sign-ups are closed.</p>
                @elseif ($mySignup)
                    <p><span @class(['pill', 'pill-pass' => $mySignup->status === 'going'])>{{ $mySignup->status === 'going' ? 'You’re going' : 'You’re on the waiting list' }}</span></p>
                    @if ($mySignup->status === 'waitlist')
                        <p class="muted small">Number {{ $waiting->values()->search(fn ($signup) => $signup->id === $mySignup->id) + 1 }} in the queue.</p>
                    @endif
                    @if ($mySignup->answer) <p class="muted small">You said: {{ $mySignup->answer }}</p> @endif
                    @if (! $event->starts_at->isPast() && ! $event->cancelled_at)
                        <form method="POST" action="{{ route('events.withdraw', $event) }}" data-confirm="Take yourself off this event?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-btn">I can’t make it</button>
                        </form>
                    @endif
                @elseif ($event->signupsOpen())
                    <form method="POST" action="{{ route('events.signup', $event) }}" class="ticket-form">
                        @csrf
                        @if ($event->ask)
                            <label class="field">
                                <span>{{ $event->ask }}</span>
                                <input type="text" name="answer" maxlength="200" required value="{{ old('answer') }}" @error('answer', 'signup') aria-invalid="true" @enderror>
                            </label>
                        @endif
                        @error('answer', 'signup') <p class="field-error">{{ $message }}</p> @enderror
                        <button type="submit" class="btn btn-primary">{{ $event->placesLeft() === 0 ? 'Join the waiting list' : 'Sign me up' }}</button>
                    </form>
                    @if ($event->signups_close_at)
                        <p class="muted small">Sign-ups close {{ $event->signups_close_at->format('D j M, H:i') }}.</p>
                    @endif
                @else
                    <p class="muted">Sign-ups are closed.</p>
                @endif
            </div>

            <div class="card">
                <dl class="facts">
                    <div><dt>Organiser</dt><dd>{{ $event->organiser?->name ?? '—' }}</dd></div>
                    <div><dt>Places</dt><dd>{{ $event->capacity === null ? 'No limit' : $event->placesLeft().' of '.$event->capacity.' left' }}</dd></div>
                </dl>
                @if ($mayManage && ! $event->cancelled_at && ! $event->starts_at->isPast())
                    <form method="POST" action="{{ route('events.cancel', $event) }}" data-confirm="Cancel this event? Everyone signed up is told.">
                        @csrf
                        <button type="submit" class="link-btn danger small">Cancel the event</button>
                    </form>
                @endif
            </div>
        </aside>
    </div>
@endsection
