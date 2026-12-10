@extends('layouts.app')

@section('title', 'Extraction (LEV)')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Extraction (LEV)</h2>
            <p class="page-sub">Local exhaust ventilation takes dust, fume and vapour away from people. Each system needs a thorough examination and test by a competent person at least every 14 months, and sooner for some processes. A failed system isn’t protecting anyone: stop the work until it is repaired and re-tested.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) > 0])><span class="muted">Failed</span><strong>{{ $counts['failed'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never examined</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Due in 30 days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Extraction">
        @foreach (\App\Http\Controllers\LevController::TABS as $key => $label)
            <a href="{{ route('lev.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('lev.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search extraction</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference, name or what it takes away" autocomplete="off">
                </label>
            </form>
            @if ($systems->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every system is in date and passed its last examination.' : 'No extraction systems here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>System</th><th>Takes away</th><th>Where</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($systems as $system)
                                <tr>
                                    <td><a href="{{ route('lev.show', $system) }}">{{ $system->reference }}</a> <div class="muted small">{{ $system->name }}</div></td>
                                    <td>{{ $system->controls }}</td>
                                    <td>{{ $system->place() }}</td>
                                    <td class="nowrap">@include('lev._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('lev.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('lev.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a system</h3>
                    @include('lev._fields', ['system' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
