@extends('layouts.app')

@section('title', 'Fridges')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Fridges</h2>
            <p class="page-sub">Read each fridge and freezer’s thermometer once a day. If it’s out of range, say what you did.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['out'] ?? 0) > 0])><span class="muted">Out of range</span><strong>{{ $counts['out'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['missing'] ?? 0) > 0])><span class="muted">No reading today</span><strong>{{ $counts['missing'] ?? 0 }}</strong></div>
        <div class="card stat-card"><span class="muted">OK today</span><strong>{{ $counts['ok'] ?? 0 }}</strong></div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($fridges->isEmpty())
                <div class="empty-state"><p><strong>No fridges yet.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Fridge</th><th>Safe range</th><th>Last reading</th><th>Today</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($fridges as $fridge)
                                <tr id="fridge-{{ $fridge->id }}">
                                    <td><a href="{{ route('fridges.show', $fridge) }}"><strong>{{ $fridge->name }}</strong></a><br><span class="muted small">{{ $fridge->kindLabel() }}@if ($fridge->place()) · {{ $fridge->place() }}@endif</span></td>
                                    <td class="nowrap">{{ $fridge->range() }}</td>
                                    <td class="nowrap">
                                        @if ($fridge->lastReading)
                                            <strong @class(['danger-text' => ! $fridge->lastReading->in_range])>{{ \App\Models\Fridge::celsius($fridge->lastReading->temperature_c) }}</strong>
                                            <br><span class="muted small">{{ $fridge->lastReading->taken_at->isToday() ? $fridge->lastReading->taken_at->format('H:i') : $fridge->lastReading->taken_at->format('j M, H:i') }}@if ($fridge->lastReading->user) · {{ $fridge->lastReading->user->name }}@endif</span>
                                        @else
                                            <span class="muted">Never</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">@include('fridges._status')</td>
                                    <td class="nowrap">@can('fridges.log') @include('fridges._log') @endcan</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($retired->isNotEmpty())
                <p class="muted small">No longer checked: @foreach ($retired as $old)<a href="{{ route('fridges.show', $old) }}">{{ $old->name }}</a>@if (! $loop->last), @endif @endforeach</p>
            @endif
        </div>
        @can('fridges.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fridges.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a fridge</h3>
                    @include('fridges._fields', ['fridge' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
