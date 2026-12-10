@extends('layouts.app')

@section('title', 'Events')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Events</h2>
            <p class="page-sub">Socials, open days and training days. Sign up to save a place; when an event is full you go on the waiting list and are told if a place comes up.</p>
        </div>
        @can('events.create')
            <div class="page-head-actions">
                <a href="{{ route('events.create') }}" class="btn btn-primary">Add an event</a>
            </div>
        @endcan
    </div>

    <nav class="tabs" aria-label="Events">
        @foreach (\App\Http\Controllers\EventController::TABS as $key => $label)
            <a href="{{ route('events.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($events->isEmpty())
        <div class="empty-state"><p><strong>{{ match ($tab) { 'mine' => 'You haven’t signed up to anything coming up.', 'past' => 'No past events yet.', default => 'Nothing planned yet.' } }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>When</th><th>Event</th><th>Places</th><th>You</th></tr></thead>
                <tbody>
                    @foreach ($events as $event)
                        @php $mine = $event->signups->firstWhere('user_id', $me->id); @endphp
                        <tr @class(['is-muted' => $event->cancelled_at])>
                            <td class="nowrap">{{ $event->starts_at->format('D j M Y, H:i') }}</td>
                            <td class="wide-cell">
                                <a href="{{ route('events.show', $event) }}">{{ $event->title }}</a>
                                @if ($event->location) <div class="muted small">{{ $event->location }}</div> @endif
                            </td>
                            <td class="nowrap">
                                @if ($event->cancelled_at)
                                    <span class="pill status-closed">Cancelled</span>
                                @elseif ($event->capacity === null)
                                    {{ $event->goingCount() }} going
                                @elseif ($event->placesLeft() === 0)
                                    <span class="pill pill-fail">Full</span>
                                @else
                                    {{ $event->placesLeft() }} of {{ $event->capacity }} left
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($mine)
                                    <span @class(['pill', 'pill-pass' => $mine->status === 'going'])>{{ $mine->status === 'going' ? 'Going' : 'Waiting list' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $events->links() }}
    @endif
@endsection
