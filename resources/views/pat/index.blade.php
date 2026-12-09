@extends('layouts.app')

@section('title', 'PAT testing')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">PAT testing</h2>
            <p class="page-sub">Portable electrical appliances and their safety tests. Don’t use anything that failed or is overdue.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) > 0])><span class="muted">Failed</span><strong>{{ $counts['failed'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) > 0])><span class="muted">Overdue or never tested</span><strong>{{ $counts['overdue'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Due in the next {{ \App\Models\PatAppliance::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Appliances">
        @foreach (\App\Http\Controllers\PatController::TABS as $key => $label)
            <a href="{{ route('pat.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('pat.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search appliances</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Code, appliance or place" autocomplete="off">
                </label>
            </form>
            @if ($appliances->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Everything is in date.' : 'No appliances.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Code</th><th>Appliance</th><th>Where</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($appliances as $appliance)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('pat.show', $appliance) }}">{{ $appliance->asset_code }}</a></td>
                                    <td>{{ $appliance->description }}</td>
                                    <td>{{ $appliance->place() }}</td>
                                    <td class="nowrap">@include('pat._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('pat.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('pat.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add an appliance</h3>
                    @include('pat._fields', ['appliance' => null])
                    <button type="submit" class="btn btn-primary">Add appliance</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
