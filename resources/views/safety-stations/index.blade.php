@extends('layouts.app')

@section('title', 'Eyewash and spill kits')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Eyewash and spill kits</h2>
            <p class="page-sub">Where every eyewash station, drench shower and spill kit is. Plumbed eyewashes and showers are flushed weekly; bottle stations and spill kits are checked monthly and restocked before their contents expire.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) + ($counts['expired'] ?? 0) > 0])><span class="muted">Failed or expired</span><strong>{{ ($counts['failed'] ?? 0) + ($counts['expired'] ?? 0) }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Check overdue</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Due soon or expiring</span><strong>{{ ($counts['due'] ?? 0) + ($counts['expiring'] ?? 0) }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Eyewash and spill kits">
        @foreach (\App\Http\Controllers\SafetyStationController::TABS as $key => $label)
            <a href="{{ route('safety-stations.index', array_filter(['tab' => $key, 'kind' => $kind])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('safety-stations.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search stations</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference or place" autocomplete="off">
                </label>
                <label class="field-inline">
                    <span class="sr-only">Show</span>
                    <select name="kind" onchange="this.form.submit()">
                        <option value="">Eyewash and spill kits</option>
                        <option value="eyewash" @selected($kind === 'eyewash')>Eyewash and showers only</option>
                        <option value="spill" @selected($kind === 'spill')>Spill kits only</option>
                    </select>
                </label>
            </form>
            @if ($stations->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' && $kind === null ? 'Everything is checked and in date.' : 'Nothing here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>What</th><th>Where</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($stations as $station)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('safety-stations.show', $station) }}">{{ $station->reference }}</a></td>
                                    <td class="nowrap">{{ \App\Models\SafetyStation::KINDS[$station->kind] ?? $station->kind }}</td>
                                    <td>{{ $station->place() }}</td>
                                    <td class="nowrap">@include('safety-stations._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('safety_stations.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('safety-stations.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a station or kit</h3>
                    @include('safety-stations._fields', ['station' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
