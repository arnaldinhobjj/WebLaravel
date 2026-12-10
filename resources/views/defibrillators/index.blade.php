@extends('layouts.app')

@section('title', 'Defibrillators')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Defibrillators</h2>
            <p class="page-sub">Where every defibrillator is, and whether it is ready. Each one is checked weekly, and its pads and battery are replaced before they expire. In an emergency, call 999 first.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) + ($counts['expired'] ?? 0) > 0])><span class="muted">Not ready</span><strong>{{ ($counts['failed'] ?? 0) + ($counts['expired'] ?? 0) }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Check overdue</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Pads or battery expire in {{ \App\Models\Defibrillator::EXPIRY_SOON_DAYS }} days</span><strong>{{ $counts['expiring'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Defibrillators">
        @foreach (\App\Http\Controllers\DefibrillatorController::TABS as $key => $label)
            <a href="{{ route('defibrillators.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('defibrillators.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search defibrillators</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference or place" autocomplete="off">
                </label>
            </form>
            @if ($defibrillators->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every defibrillator is checked and ready.' : 'No defibrillators here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>Where</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($defibrillators as $defibrillator)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('defibrillators.show', $defibrillator) }}">{{ $defibrillator->reference }}</a></td>
                                    <td>{{ $defibrillator->place() }} @if ($defibrillator->outside) <span class="muted small">· outside, public access</span> @endif</td>
                                    <td class="nowrap">@include('defibrillators._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('defibrillators.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('defibrillators.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a defibrillator</h3>
                    @include('defibrillators._fields', ['defibrillator' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
