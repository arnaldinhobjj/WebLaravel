@extends('layouts.app')

@section('title', 'Pressure systems')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Pressure systems</h2>
            <p class="page-sub">Air compressors, steam boilers, autoclaves and other pressure systems. Each needs a written scheme of examination drawn up by a competent person, and examinations as often as the scheme says. A system found unsafe must not be used until it has been repaired and examined again.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['unsafe'] ?? 0) > 0])><span class="muted">Do not use</span><strong>{{ $counts['unsafe'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['repairs'] ?? 0) > 0])><span class="muted">Repairs open</span><strong>{{ $repairsOpen }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['no_scheme'] ?? 0) > 0])><span class="muted">No written scheme</span><strong>{{ $counts['no_scheme'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never examined</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
        <div class="card stat-card"><span class="muted">Due in 30 days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
    </div>

    <nav class="tabs" aria-label="Pressure systems">
        @foreach (\App\Http\Controllers\PressureSystemController::TABS as $key => $label)
            <a href="{{ route('pressure.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div @class(['ticket-layout' => auth()->user()->can('pressure.edit')])>
        <div>
            <form method="GET" action="{{ route('pressure.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search pressure systems</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference, name, kind or where" autocomplete="off">
                </label>
            </form>
            @if ($systems->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every system has a scheme, is in date and is safe to use.' : 'No pressure systems here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>System</th><th>Kind</th><th>Where</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($systems as $system)
                                <tr>
                                    <td><a href="{{ route('pressure.show', $system) }}">{{ $system->reference }}</a> <div class="muted small">{{ $system->name }}</div></td>
                                    <td>{{ $system->kindLabel() }}</td>
                                    <td>{{ $system->place() }}</td>
                                    <td>@include('pressure._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('pressure.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('pressure.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a system</h3>
                    @include('pressure._fields', ['system' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
