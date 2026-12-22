@extends('layouts.app')

@section('title', 'Fleet')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Fleet <x-icon name="truck" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Company vehicles, when their MOT and service are due, and how far they have gone.</p>
        </div>
        <div class="page-head-actions">
            <x-export-links :url="route('reports.exports.register', 'vehicles')" />
            @can('fleet.create')
                <a href="{{ route('fleet.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Add a vehicle</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Fleet">
        @foreach (\App\Models\Vehicle::TABS as $key => $label)
            <a href="{{ route('fleet.index', array_filter(['tab' => $key === 'all' ? null : $key, 'q' => $term])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('fleet.index') }}" class="filters">
        @if ($tab !== 'all') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search vehicles</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Registration, make or driver" autocomplete="off">
        </label>
    </form>

    @if ($vehicles->isEmpty())
        <div class="empty-state">
            <x-icon name="truck" :size="28" />
            <p><strong>No vehicles here.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Vehicle</th><th>Kind</th><th>Driver</th><th>MOT</th><th>Service</th><th class="num">Mileage</th><x-custom-field-headings :columns="$customColumns" /></tr></thead>
                <tbody>
                    @foreach ($vehicles as $vehicle)
                        <tr>
                            <td><a href="{{ route('fleet.show', $vehicle) }}"><strong class="registration">{{ $vehicle->registration }}</strong></a> {{ $vehicle->make_model }}</td>
                            <td>{{ $vehicle->kindLabel() }}</td>
                            <td>{{ $vehicle->driver?->name ?? 'Pool' }}</td>
                            <td class="nowrap">@include('fleet._due', ['date' => $vehicle->mot_due_on])</td>
                            <td class="nowrap">@include('fleet._due', ['date' => $vehicle->service_due_on])</td>
                            <td class="num nowrap">{{ $vehicle->latestReading ? number_format($vehicle->latestReading->odometer) : '—' }}</td>
                            <x-custom-field-cells :columns="$customColumns" :record="$vehicle" />
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
