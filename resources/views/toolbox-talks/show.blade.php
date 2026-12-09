@extends('layouts.app')

@section('title', $talk->topic)

@section('content')
    <a href="{{ route('toolbox-talks.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Toolbox talks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $talk->topic }}</h2>
            <p class="page-sub">{{ $talk->given_on->format('l j F Y') }} · given by {{ $talk->givenBy?->name ?? 'someone who has left' }}@if ($talk->location) · {{ $talk->location }}@endif</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($talk->notes)
                <div class="card prose">{!! nl2br(e($talk->notes)) !!}</div>
            @else
                <p class="muted">No key points recorded.</p>
            @endif
        </div>
        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Heard by {{ $talk->attendees->count() }}</h3>
                <ul class="plain-list">
                    @foreach ($talk->attendees as $person)
                        <li><a href="{{ route('directory.show', $person) }}">{{ $person->name }}</a></li>
                    @endforeach
                </ul>
            </div>
            @if ($talk->user_id === auth()->id() || auth()->user()->can('toolbox_talks.edit'))
                <form method="POST" action="{{ route('toolbox-talks.destroy', $talk) }}" data-confirm="Remove this talk and who heard it?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this talk</button></p>
                </form>
            @endif
        </aside>
    </div>
@endsection
