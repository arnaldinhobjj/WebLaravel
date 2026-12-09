@extends('layouts.app')

@section('title', 'Lifting equipment')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Lifting equipment</h2>
            <p class="page-sub">Forklifts, hoists, slings and lifts, their safe working loads, and the thorough examinations (LOLER) that say they are safe to use. Check here before you lift.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['unsafe'] ?? 0) + ($counts['repair_overdue'] ?? 0) + ($counts['never'] ?? 0) + ($counts['overdue'] ?? 0) > 0])><span class="muted">Don’t use</span><strong>{{ ($counts['unsafe'] ?? 0) + ($counts['repair_overdue'] ?? 0) + ($counts['never'] ?? 0) + ($counts['overdue'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Defects to fix</span><strong>{{ $counts['defects'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Exam due in {{ \App\Models\LiftingEquipment::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Lifting equipment">
        @foreach (\App\Http\Controllers\LiftingEquipmentController::TABS as $key => $label)
            <a href="{{ route('lifting.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('lifting.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search lifting equipment</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference, name or place" autocomplete="off">
                </label>
            </form>
            @if ($items->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Everything is examined and in date.' : 'No lifting equipment here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>Equipment</th><th>Where</th><th class="num">SWL</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('lifting.show', $item) }}">{{ $item->reference }}</a></td>
                                    <td>{{ $item->name }} <span class="muted small">· {{ \App\Models\LiftingEquipment::KINDS[$item->kind] ?? $item->kind }}@if ($item->lifts_people), lifts people @endif</span></td>
                                    <td>{{ $item->place() }}</td>
                                    <td class="num nowrap">{{ $item->loadLabel() }}</td>
                                    <td class="nowrap">@include('lifting._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('lifting.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('lifting.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add equipment</h3>
                    @include('lifting._fields', ['item' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
