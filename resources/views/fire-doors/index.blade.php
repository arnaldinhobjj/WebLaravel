@extends('layouts.app')

@section('title', 'Fire doors')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Fire doors</h2>
            <p class="page-sub">Each fire door is inspected every six months, or every three if it sees heavy use: does it close and latch, are the gaps and seals right, and is it never propped open.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) > 0])><span class="muted">Failed</span><strong>{{ $counts['failed'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never inspected</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Due in {{ \App\Models\FireDoor::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Fire doors">
        @foreach (\App\Http\Controllers\FireDoorController::TABS as $key => $label)
            <a href="{{ route('fire-doors.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('fire-doors.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search fire doors</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference or place" autocomplete="off">
                </label>
            </form>
            @if ($doors->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every fire door is inspected and in date.' : 'No fire doors here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>Where</th><th>Rating</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($doors as $door)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('fire-doors.show', $door) }}">{{ $door->reference }}</a></td>
                                    <td>{{ $door->place() }}</td>
                                    <td class="nowrap">{{ $door->rating }}</td>
                                    <td class="nowrap">@include('fire-doors._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('fire_safety.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fire-doors.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a fire door</h3>
                    @include('fire-doors._fields', ['door' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
