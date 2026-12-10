@extends('layouts.app')

@section('title', 'Ladders')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Ladders</h2>
            <p class="page-sub">Every ladder and set of steps gets a detailed inspection every six months, or every three if it is used a lot. Check the status before you climb: anything failed or overdue must not be used.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) > 0])><span class="muted">Failed</span><strong>{{ $counts['failed'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never inspected</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Due in {{ \App\Models\Ladder::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Ladders">
        @foreach (\App\Http\Controllers\LadderController::TABS as $key => $label)
            <a href="{{ route('ladders.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('ladders.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search ladders</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference or place" autocomplete="off">
                </label>
            </form>
            @if ($ladders->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every ladder is inspected and in date.' : 'No ladders here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>Where</th><th>Kind</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($ladders as $ladder)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('ladders.show', $ladder) }}">{{ $ladder->reference }}</a></td>
                                    <td>{{ $ladder->place() }}</td>
                                    <td class="nowrap">{{ \App\Models\Ladder::KINDS[$ladder->kind] ?? $ladder->kind }}</td>
                                    <td class="nowrap">@include('ladders._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('ladders.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('ladders.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a ladder</h3>
                    @include('ladders._fields', ['ladder' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
