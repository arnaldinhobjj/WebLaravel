@extends('layouts.app')

@section('title', 'Calendar')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $month->format('F Y') }}</h2>
            <p class="page-sub">
                @if ($kinds === [])
                    Nothing you have access to shows here yet.
                @else
                    @foreach ($kinds as $kind => $label)
                        <span class="cal-legend cal-{{ $kind }}">{{ $label }}</span>
                    @endforeach
                @endif
            </p>
        </div>
        <nav class="week-nav" aria-label="Month">
            <a href="{{ route('calendar.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn" aria-label="Previous month"><x-icon name="arrow-left" :size="16" /></a>
            <a href="{{ route('calendar.index') }}" class="btn">Today</a>
            <a href="{{ route('calendar.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn" aria-label="Next month"><x-icon name="chevron-right" :size="16" /></a>
        </nav>
    </div>

    <div class="calendar card" role="table" aria-label="{{ $month->format('F Y') }}">
        <div class="cal-row cal-head" role="row">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                <div role="columnheader">{{ $weekday }}</div>
            @endforeach
        </div>
        @foreach ($weeks as $week)
            <div class="cal-row" role="row">
                @foreach ($week as $day)
                    @php $list = $entries[$day->toDateString()] ?? []; @endphp
                    <div role="cell" @class(['cal-day', 'is-other-month' => ! $day->isSameMonth($month), 'is-today' => $day->isToday(), 'is-empty' => $list === [] && ! $day->isToday()])>
                        <span class="cal-date">@if ($day->isToday())<span class="sr-only">Today, </span>@endif{{ $day->format('j') }}<span class="cal-date-month">{{ $day->format(' M') }}</span></span>
                        @foreach (array_slice($list, 0, \App\Http\Controllers\CalendarController::PER_DAY) as $entry)
                            <a href="{{ $entry['url'] }}" class="cal-entry cal-{{ $entry['kind'] }}" title="{{ $entry['label'] }}{{ $entry['detail'] ? ' · '.$entry['detail'] : '' }}">
                                @if ($entry['detail'])<span class="cal-detail">{{ $entry['detail'] }}</span>@endif
                                <span class="cal-label">{{ $entry['label'] }}</span>
                            </a>
                        @endforeach
                        @if (count($list) > \App\Http\Controllers\CalendarController::PER_DAY)
                            <details class="cal-more">
                                <summary>+ {{ count($list) - \App\Http\Controllers\CalendarController::PER_DAY }} more</summary>
                                @foreach (array_slice($list, \App\Http\Controllers\CalendarController::PER_DAY) as $entry)
                                    <a href="{{ $entry['url'] }}" class="cal-entry cal-{{ $entry['kind'] }}">
                                        @if ($entry['detail'])<span class="cal-detail">{{ $entry['detail'] }}</span>@endif
                                        <span class="cal-label">{{ $entry['label'] }}</span>
                                    </a>
                                @endforeach
                            </details>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    @php $hasCalendarLink = auth()->user()->calendar_token !== null; $feedUrl = session('calendar_feed_url'); @endphp
    <section class="card calendar-subscribe" id="subscribe">
        <h3 class="sub-title"><x-icon name="calendar" :size="18" /> Subscribe in your own calendar</h3>
        <p class="muted">A private link to your shifts, approved leave, room, desk, pool car and charger bookings, on-call weeks, events you’re going to, your next one-to-ones (and your team’s), access reviews you have to do and the change windows you asked for, for Outlook, Google Calendar or your phone. Your calendar app checks it for changes every hour or so. Anyone with the link can see these, so keep it to yourself.</p>
        @if ($hasCalendarLink)
            @if ($feedUrl)
                <div class="feed-link">
                    <input type="text" readonly value="{{ $feedUrl }}" aria-label="Your calendar link" onclick="this.select()">
                    <button type="button" class="btn" data-copy="{{ $feedUrl }}">Copy link</button>
                </div>
                <p class="muted">Copy it now: for your safety it is only shown this once.</p>
            @else
                <p>Your subscription link is on. It is only shown when it is made, so if you have lost it, make a new link.</p>
            @endif
            <div class="feed-actions">
                <form method="POST" action="{{ route('calendar.feed.reset') }}" data-confirm="Make a new link? The old one stops working, so you will need to subscribe again.">
                    @csrf
                    <button type="submit" class="link-btn">Make a new link</button>
                </form>
                <form method="POST" action="{{ route('calendar.feed.destroy') }}" data-confirm="Turn off your calendar link?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="link-btn danger">Turn it off</button>
                </form>
            </div>
        @else
            <form method="POST" action="{{ route('calendar.feed.reset') }}">
                @csrf
                <button type="submit" class="btn btn-primary">Get my link</button>
            </form>
        @endif
    </section>
@endsection
