@extends('layouts.app')

@section('title', $focus ? $focus->name.'’s team' : 'Org chart')

@section('content')
    <a href="{{ $focus ? route('directory.org-chart') : route('directory.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $focus ? 'Whole org chart' : 'Directory' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $focus ? $focus->name.'’s team' : 'Org chart' }}</h2>
            <p class="page-sub">Who reports to whom, from each person’s manager in their profile.</p>
        </div>
    </div>

    @if ($above !== [])
        <nav class="card" aria-label="Managers above">
            <span class="muted small">Reports to:</span>
            @foreach ($above as $manager)
                <a href="{{ route('directory.org-chart', ['person' => $manager->username]) }}">{{ $manager->name }}</a>@if (! $loop->last) › @endif
            @endforeach
        </nav>
    @endif

    @if ($tree === [])
        <div class="empty-state"><p><strong>No managers set yet.</strong></p><p>Set each person’s manager on their profile and the chart builds itself.</p></div>
    @else
        <div class="card">
            <ul class="org-tree">
                @foreach ($tree as $node)
                    @include('directory._org-node', ['node' => $node])
                @endforeach
            </ul>
        </div>
    @endif

    @if ($unplaced !== [])
        <h3 class="sub-title">No manager or team set ({{ count($unplaced) }})</h3>
        <div class="card">
            <p class="muted small">
                @foreach ($unplaced as $person)
                    <a href="{{ route('directory.show', $person) }}">{{ $person->name }}</a>@if (! $loop->last), @endif
                @endforeach
            </p>
        </div>
    @endif
@endsection
