@extends('layouts.app')

@section('title', 'Buildings')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Buildings <x-icon name="building" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Every building and site, who looks after it and what needs attention there.</p>
        </div>
        <div class="page-head-actions">
            <x-export-links :url="route('reports.exports.register', 'buildings')" />
            @can('buildings.create')
                <a href="{{ route('buildings.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New building</a>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('buildings.index') }}" class="filters">
        <label class="field-inline directory-search">
            <span class="sr-only">Search buildings</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Name, code or address" autocomplete="off">
        </label>
        <button type="submit" class="btn">Search</button>
    </form>

    @if ($buildings->isEmpty())
        <div class="empty-state">
            <x-icon name="building" :size="28" />
            <p><strong>{{ $term === '' ? 'No buildings yet.' : 'No building matches.' }}</strong></p>
        </div>
    @else
        <ul class="directory-grid">
            @foreach ($buildings as $building)
                <li class="card building-card">
                    <a href="{{ route('buildings.show', $building) }}" class="directory-name">{{ $building->label() }}</a>
                    <span class="muted small">{{ $building->address ?? 'No address' }}</span>
                    <span class="small">Contact: {{ $building->contact?->name ?? 'nobody' }}</span>
                    @foreach ($customColumns->fields as $field)
                        @php($value = $customColumns->listValue($building, $field))
                        @if ($value !== '')
                            <span class="small custom-field-line">{{ $field->label }}: {{ $value }}</span>
                        @endif
                    @endforeach
                    <span class="building-counts">
                        @can('maintenance.view')
                            <span class="pill">{{ $building->maintenance_tasks_count }} {{ str('task')->plural($building->maintenance_tasks_count) }}</span>
                            @if ($building->overdue_count > 0)
                                <span class="pill pill-fail">{{ $building->overdue_count }} overdue</span>
                            @endif
                        @endcan
                        @can('work_orders.view')
                            @if ($building->open_work_orders_count > 0)
                                <span class="pill status-open">{{ $building->open_work_orders_count }} open work {{ str('order')->plural($building->open_work_orders_count) }}</span>
                            @endif
                        @endcan
                        @can('incidents.view_all')
                            @if ($building->open_incidents_count > 0)
                                <span class="pill severity-high">{{ $building->open_incidents_count }} open {{ str('incident')->plural($building->open_incidents_count) }}</span>
                            @endif
                        @endcan
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
