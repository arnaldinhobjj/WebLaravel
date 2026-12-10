@extends('layouts.app')

@section('title', 'Racking')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Racking</h2>
            <p class="page-sub">Pallet racking gets an in-house inspection every month and an expert (SEMA) inspection every year. Anyone who sees damage reports it: red means offload now and keep out of use; amber means repair within four weeks; green means watch it.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['red'] ?? 0) > 0])><span class="muted">Red: out of use</span><strong>{{ $counts['red'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Amber to repair</span><strong>{{ $counts['amber'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Inspection overdue</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Racking">
        @foreach (\App\Http\Controllers\RackingController::TABS as $key => $label)
            <a href="{{ route('racking.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('racking.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search racking</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Run or description" autocomplete="off">
                </label>
            </form>
            @if ($runs->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'No damage to deal with and every inspection is in date.' : 'No racking here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Run</th><th>Warehouse</th><th>Open damage</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($runs as $run)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('racking.show', $run) }}">{{ $run->reference }}</a> @if ($run->description) <div class="muted small">{{ $run->description }}</div> @endif</td>
                                    <td>{{ $run->warehouse?->name }}</td>
                                    <td class="nowrap">{{ $run->openDamages->count() ?: '' }}</td>
                                    <td class="nowrap">@include('racking._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('racking.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('racking.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a run</h3>
                    @include('racking._fields', ['run' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
