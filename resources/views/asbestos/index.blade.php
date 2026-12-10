@extends('layouts.app')

@section('title', 'Asbestos')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Asbestos</h2>
            <p class="page-sub">Where asbestos is, or is presumed to be. Check here before drilling, cutting or fixing anything to walls, ceilings or floors.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['damaged'] ?? 0) > 0])><span class="muted">Poor or damaged</span><strong>{{ $counts['damaged'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) > 0])><span class="muted">Inspection overdue</span><strong>{{ $counts['overdue'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Due in the next {{ \App\Models\AsbestosItem::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Asbestos">
        @foreach (\App\Http\Controllers\AsbestosController::TABS as $key => $label)
            <a href="{{ route('asbestos.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('asbestos.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search the register</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference, material or place" autocomplete="off">
                </label>
            </form>
            @if ($items->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Everything is in date and in good order.' : 'Nothing on the register.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>Material</th><th>Where</th><th>Risk</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('asbestos.show', $item) }}">{{ $item->reference }}</a></td>
                                    <td>{{ $item->material }} @if ($item->identified === 'presumed') <span class="muted small">(presumed)</span> @endif</td>
                                    <td>{{ $item->place() }}</td>
                                    <td class="nowrap">@include('asbestos._risk')</td>
                                    <td class="nowrap">@include('asbestos._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('asbestos.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('asbestos.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add to the register</h3>
                    @include('asbestos._fields', ['item' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
