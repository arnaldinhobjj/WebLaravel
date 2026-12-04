@extends('layouts.app')

@section('title', 'Activity')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Activity <x-icon name="rotate" :size="26" class="title-icon" /></h2>
            <p class="page-sub">What happened across Fort Vale in the last {{ \App\Http\Controllers\ActivityController::DAYS }} days, as far as you may see it.</p>
        </div>
    </div>

    @if (count($kinds) > 1)
        <nav class="saved-views" aria-label="Show">
            <a href="{{ route('activity.index') }}" @class(['view-chip', 'is-active' => $only === null]) @if ($only === null) aria-current="page" @endif>Everything</a>
            @foreach ($kinds as $key => $kind)
                <a href="{{ route('activity.index', ['kind' => $key]) }}" @class(['view-chip', 'is-active' => $only === $key]) @if ($only === $key) aria-current="page" @endif>
                    <span class="activity-dot activity-{{ $key }}" aria-hidden="true"></span> {{ $kind['label'] }}
                </a>
            @endforeach
        </nav>
    @endif

    @if ($days->isEmpty())
        <div class="empty-state">
            <x-icon name="clock" :size="28" />
            <p><strong>Nothing happened here in the last {{ \App\Http\Controllers\ActivityController::DAYS }} days.</strong></p>
        </div>
    @else
        @foreach ($days as $date => $events)
            @php $day = \Illuminate\Support\Carbon::parse($date); @endphp
            <h3 class="sub-title">{{ $day->isToday() ? 'Today' : ($day->isYesterday() ? 'Yesterday' : $day->format('l j F')) }}</h3>
            <ol class="card activity-feed">
                @foreach ($events as $event)
                    <li>
                        <span class="activity-dot activity-{{ $event['kind'] }}" title="{{ $kinds[$event['kind']]['label'] }}"></span>
                        <time class="muted" datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->format('H:i') }}</time>
                        <span class="activity-text">
                            <strong>{{ $event['actor'] }}</strong> {{ $event['text'] }}
                            @if ($event['target'] !== '')
                                · <a href="{{ $event['url'] }}">{{ $event['target'] }}</a>
                            @else
                                · <a href="{{ $event['url'] }}">Open</a>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        @endforeach
    @endif
@endsection
