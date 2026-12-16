@extends('layouts.app')

@section('title', 'Incidents')

@php
    $query = fn (array $changes) => array_filter(array_merge($filters, ['tab' => $tab === 'active' ? null : $tab], $changes), fn ($v) => $v !== null && $v !== '');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Incidents <x-icon name="bell" :size="26" class="title-icon" /></h2>
            <p class="page-sub">{{ $seesAll ? 'Safety, security and environmental incidents and near misses across Fort Vale.' : 'Incidents you reported or are investigating.' }}</p>
        </div>
        <div class="page-head-actions">
            @if ($daysSinceInjury !== null)
                <span class="days-since" title="Days since the last incident reported as an injury">
                    <strong>{{ $daysSinceInjury }}</strong> {{ str('day')->plural($daysSinceInjury) }} since the last injury
                </span>
            @endif
            @can('incidents.edit')
                <a href="{{ route('incidents.posters') }}" class="btn" title="Posters people scan to report a near miss without signing in">QR posters</a>
            @endcan
            @can('incidents.create')
                <a href="{{ route('incidents.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Report an incident</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Incidents">
        @foreach (\App\Models\Incident::TABS as $key => $label)
            <a href="{{ route('incidents.index', $query(['tab' => $key === 'active' ? null : $key])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('incidents.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'active')
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search incidents</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Title or location" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Type</span>
            <select name="type">
                <option value="">Any</option>
                @foreach (\App\Models\Incident::TYPES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['type'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="field-inline">
            <span>Severity</span>
            <select name="severity">
                <option value="">Any</option>
                @foreach (\App\Models\Incident::SEVERITIES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['severity'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if ($incidents->isEmpty())
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>{{ $tab === 'active' ? 'No open incidents.' : 'No incidents here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Incident</th><th>Type</th><th>Severity</th><th>When</th><th>Where</th><th>Status</th><th>Investigator</th></tr></thead>
                <tbody>
                    @foreach ($incidents as $incident)
                        <tr>
                            <td><a href="{{ route('incidents.show', $incident) }}"><strong>#{{ $incident->id }} {{ $incident->title }}</strong></a><br><span class="muted small">Reported by {{ $incident->reporter?->name ?? 'someone' }}</span>@include('incidents._riddor-pill')</td>
                            <td>{{ $incident->typeLabel() }}</td>
                            <td>@include('incidents._severity')</td>
                            <td class="nowrap">{{ $incident->occurred_at->format('j M Y, H:i') }}</td>
                            <td>{{ $incident->location ?? '—' }}</td>
                            <td><span @class(['pill', 'status-open' => $incident->status === 'open', 'status-in_progress' => $incident->status === 'investigating', 'status-closed' => $incident->isClosed()])>{{ $incident->statusLabel() }}</span></td>
                            <td>{{ $incident->owner?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $incidents->links() }}
    @endif
@endsection
