@extends('layouts.app')

@section('title', 'F-gas')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">F-gas</h2>
            <p class="page-sub">Air conditioning, heat pumps, chillers and cold rooms that hold fluorinated refrigerant. How much each holds, in tonnes of CO2 equivalent, sets how often a certified engineer must check it for leaks: from 5 tonnes every 12 months, from 50 every 6 and from 500 every 3, half as often with automatic leak detection. A leak is repaired as soon as possible and checked again within a month.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['leak'] ?? 0) > 0])><span class="muted">Leaking</span><strong>{{ $counts['leak'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never checked</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
        <div class="card stat-card"><span class="muted">Due in 30 days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        <div class="card stat-card"><span class="muted">Held, tonnes CO2e</span><strong>{{ number_format($tonnes, 1) }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $addedKg > 0])><span class="muted">Topped up, last 12 months</span><strong>{{ number_format($addedKg, 2) }} kg</strong><span class="muted small">{{ number_format($addedTonnes, 2) }} t CO2e</span></div>
    </div>

    <nav class="tabs" aria-label="F-gas">
        @foreach (\App\Http\Controllers\FgasController::TABS as $key => $label)
            <a href="{{ route('fgas.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div @class(['ticket-layout' => auth()->user()->can('fgas.edit')])>
        <div>
            <form method="GET" action="{{ route('fgas.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search F-gas units</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference, name, refrigerant or where" autocomplete="off">
                </label>
            </form>
            @if ($units->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'No leaks, and every check is in date.' : 'No units here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Unit</th><th>Refrigerant</th><th>t CO2e</th><th>Where</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($units as $unit)
                                <tr>
                                    <td><a href="{{ route('fgas.show', $unit) }}">{{ $unit->reference }}</a> <div class="muted small">{{ $unit->name }}</div></td>
                                    <td class="nowrap">{{ $unit->refrigerant }} <div class="muted small">{{ number_format($unit->charge_kg, 2) }} kg</div></td>
                                    <td>{{ number_format($unit->tonnesCo2e(), 2) }}</td>
                                    <td>{{ $unit->place() }}</td>
                                    <td>@include('fgas._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('fgas.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fgas.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a unit</h3>
                    @include('fgas._fields', ['unit' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
