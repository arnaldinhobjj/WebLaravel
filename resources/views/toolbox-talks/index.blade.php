@extends('layouts.app')

@section('title', 'Toolbox talks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Toolbox talks</h2>
            <p class="page-sub">Short safety talks given on the floor, and who heard them. You’ve heard {{ $heardThisYear }} this year.</p>
        </div>
        @can('toolbox_talks.create')
            <div class="page-head-actions">
                <a href="{{ route('toolbox-talks.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Record a talk</a>
            </div>
        @endcan
    </div>

    <nav class="tabs" aria-label="Talks">
        <a href="{{ route('toolbox-talks.index') }}" @class(['tab', 'is-active' => ! $mine]) @unless ($mine) aria-current="page" @endunless>All talks</a>
        <a href="{{ route('toolbox-talks.index', ['show' => 'mine']) }}" @class(['tab', 'is-active' => $mine]) @if ($mine) aria-current="page" @endif>Talks I heard</a>
    </nav>

    <form method="GET" action="{{ route('toolbox-talks.index') }}" class="filters">
        @if ($mine) <input type="hidden" name="show" value="mine"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search talks</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $search }}" placeholder="Topic" autocomplete="off">
        </label>
    </form>

    @if ($talks->isEmpty())
        <div class="empty-state"><p><strong>No talks {{ $search !== '' ? 'match' : 'yet' }}.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Date</th><th>Topic</th><th>Given by</th><th>Where</th><th class="num">Heard by</th></tr></thead>
                <tbody>
                    @foreach ($talks as $talk)
                        <tr>
                            <td class="nowrap">{{ $talk->given_on->format('j M Y') }}</td>
                            <td class="wide-cell"><a href="{{ route('toolbox-talks.show', $talk) }}">{{ $talk->topic }}</a></td>
                            <td class="nowrap">{{ $talk->givenBy?->name ?? '—' }}</td>
                            <td>{{ $talk->location ?? '' }}</td>
                            <td class="num">{{ $talk->attendees_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $talks->links() }}
    @endif
@endsection
