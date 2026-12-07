@extends('layouts.app')

@section('title', 'Rooms')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Rooms <x-icon name="building" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who has which room on {{ $day->isToday() ? 'today, ' : '' }}{{ $day->format('l j F Y') }}.</p>
        </div>
        <div class="page-head-actions">
            <nav class="week-nav" aria-label="Day">
                <a href="{{ route('rooms.index', ['date' => $day->subDay()->toDateString()]) }}" class="btn" aria-label="Day before"><x-icon name="arrow-left" :size="16" /></a>
                <a href="{{ route('rooms.index') }}" class="btn">Today</a>
                <a href="{{ route('rooms.index', ['date' => $day->addDay()->toDateString()]) }}" class="btn" aria-label="Day after"><x-icon name="chevron-right" :size="16" /></a>
            </nav>
            @can('rooms.create')
                <a href="{{ route('rooms.create') }}" class="btn">Add a room</a>
            @endcan
            @can('rooms.book')
                <a href="{{ route('rooms.book', ['date' => $day->toDateString()]) }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Book a room</a>
            @endcan
        </div>
    </div>

    @if ($rooms->isEmpty())
        <div class="empty-state">
            <x-icon name="building" :size="28" />
            <p><strong>No rooms yet.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table room-day">
                <thead><tr><th>Room</th><th>Booked</th><th></th></tr></thead>
                <tbody>
                    @foreach ($rooms as $room)
                        <tr>
                            <td>
                                <strong>{{ $room->name }}</strong>
                                @if ($room->summary()) <br><span class="muted small">{{ $room->summary() }}</span> @endif
                                @can('rooms.edit') <br><a href="{{ route('rooms.edit', $room) }}" class="small">Edit</a> @endcan
                            </td>
                            <td>
                                @forelse ($room->bookings as $booking)
                                    <div @class(['room-booking', 'is-mine' => $booking->user_id === $me->id, 'is-past' => $booking->ends_at->isPast()])>
                                        <span class="nowrap"><strong>{{ $booking->timeRange() }}</strong></span>
                                        <span>{{ $booking->title }} @if ($booking->series_id)<span class="muted" title="Weekly">↻</span>@endif <span class="muted">· {{ $booking->user->name }}</span></span>
                                        @if ($booking->canBeCancelledBy($me))
                                            <form method="POST" action="{{ route('rooms.bookings.destroy', $booking) }}" data-confirm="Cancel {{ $booking->title }} ({{ $booking->timeRange() }})?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Cancel</button>
                                            </form>
                                            @if ($booking->series_id)
                                                <form method="POST" action="{{ route('rooms.bookings.destroy', [$booking, 'series' => 1]) }}" data-confirm="Cancel {{ $booking->title }} this week and every week after?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="link-btn danger small">Cancel the rest</button>
                                                </form>
                                            @endif
                                        @endif
                                    </div>
                                @empty
                                    <span class="muted">Free all day</span>
                                @endforelse
                            </td>
                            <td class="num">
                                @can('rooms.book')
                                    @unless ($day->endOfDay()->isPast())
                                        <a href="{{ route('rooms.book', ['room' => $room->id, 'date' => $day->toDateString()]) }}" class="btn">Book</a>
                                    @endunless
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($mine->isNotEmpty())
        <h3 class="sub-title">Your bookings</h3>
        <ul class="plain-list">
            @foreach ($mine as $booking)
                <li><a href="{{ route('rooms.index', ['date' => $booking->starts_at->toDateString()]) }}">{{ $booking->starts_at->format('D j M') }} {{ $booking->timeRange() }}</a> · {{ $booking->room->name }} · {{ $booking->title }}</li>
            @endforeach
        </ul>
    @endif
@endsection
