@extends('layouts.app')

@section('title', 'Right to work')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Right to work</h2>
            <p class="page-sub">Everyone needs a right-to-work check on file from before they start. Someone with time-limited permission needs a follow-up check before it runs out. Only HR can see this page.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['missing'] ?? 0) > 0])><span class="muted">No check on file</span><strong>{{ $counts['missing'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['expired'] ?? 0) > 0])><span class="muted">Permission run out</span><strong>{{ $counts['expired'] ?? 0 }}</strong></div>
        <div class="card stat-card"><span class="muted">Follow-up due in {{ \App\Models\RightToWorkCheck::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
    </div>

    <nav class="tabs" aria-label="Right to work">
        @foreach (\App\Http\Controllers\RightToWorkController::TABS as $key => $label)
            <a href="{{ route('right-to-work.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('right-to-work.index') }}" class="filters">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label class="field-inline directory-search">
            <span class="sr-only">Search people</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $search }}" placeholder="Name" autocomplete="off">
        </label>
    </form>

    @if ($people->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Everyone has an in-date check on file.' : 'Nobody here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Person</th><th>Last check</th><th>Against</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($people as $person)
                        <tr>
                            <td><a href="{{ route('right-to-work.show', $person) }}">{{ $person->name }}</a> @if ($person->job_title) <div class="muted small">{{ $person->job_title }}</div> @endif</td>
                            <td class="nowrap">{{ $person->lastRightToWorkCheck?->checked_on->format('j M Y') }}</td>
                            <td>{{ $person->lastRightToWorkCheck ? (\App\Models\RightToWorkCheck::DOCUMENTS[$person->lastRightToWorkCheck->document] ?? '') : '' }}</td>
                            <td class="nowrap">@include('right-to-work._status')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
