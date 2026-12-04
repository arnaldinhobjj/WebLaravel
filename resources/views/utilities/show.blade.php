@extends('layouts.app')

@section('title', $meter->name)

@php
    $fmt = fn (float $value): string => \App\Models\Meter::formatNumber($value);
    $highest = max(array_column($chart, 'per_day') ?: [0]);
@endphp

@section('content')
    <a href="{{ route('utilities.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Utilities</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $meter->name }}</h2>
            <p class="page-sub">
                {{ collect([$meter->utilityLabel(), $meter->building?->label(), $meter->serial ? 'serial '.$meter->serial : null, 'read every '.$meter->read_every_days.' '.str('day')->plural($meter->read_every_days)])->filter()->implode(' · ') }}
                @if ($meter->isReadingOverdue()) <span class="pill pill-fail">Reading overdue</span> @endif
            </p>
        </div>
        <div class="page-head-actions">
            @can('utilities.edit')
                <a href="{{ route('utilities.edit', $meter) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Use per day ({{ $meter->unit }})</h3>
            @if ($chart === [])
                <p class="muted">Two readings are needed to show use.</p>
            @else
                <figure class="card usage-chart" aria-label="Use per day between readings">
                    <ol class="usage-bars">
                        @foreach ($chart as $period)
                            <li @class(['is-unusual' => $period['unusual']]) title="{{ $period['from']->format('j M') }} – {{ $period['to']->format('j M Y') }}: {{ $fmt($period['used']) }} {{ $meter->unit }} in {{ $period['days'] }} {{ str('day')->plural($period['days']) }}">
                                <span class="usage-value">{{ $fmt($period['per_day']) }}</span>
                                <span class="usage-bar" style="height: {{ $highest > 0 ? max(2, round($period['per_day'] / $highest * 100)) : 2 }}%"></span>
                                <span class="usage-label">{{ $period['to']->format('j M') }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <figcaption class="muted small">Each bar is the average use per day up to that reading.@if (collect($chart)->contains('unusual', true)) Red bars are more than {{ \App\Models\Meter::UNUSUAL_FACTOR }}× the usual.@endif</figcaption>
                </figure>
            @endif

            <h3 class="sub-title">Readings</h3>
            @if ($meter->readings->isEmpty())
                <p class="muted">No readings yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Read on</th><th>Reading</th><th>Used since last</th><th>By</th><th>Note</th>@can('utilities.delete')<th><span class="sr-only">Remove</span></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($meter->readings->sortByDesc('read_on') as $reading)
                                @php $period = $periodsByEnd->get($reading->read_on->toDateString()); @endphp
                                <tr>
                                    <td class="nowrap">{{ $reading->read_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $fmt($reading->value) }} {{ $meter->unit }}</td>
                                    <td class="nowrap">
                                        @if ($period)
                                            {{ $fmt($period['used']) }} <span class="muted small">in {{ $period['days'] }} {{ str('day')->plural($period['days']) }}</span>
                                            @if ($period['unusual']) <span class="pill pill-fail">High</span> @endif
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                    <td>{{ $reading->user?->name ?? '—' }}</td>
                                    <td>{{ $reading->note ?? '' }}</td>
                                    @can('utilities.delete')
                                        <td>
                                            <form method="POST" action="{{ route('utilities.readings.destroy', [$meter, $reading]) }}" data-confirm="Remove the reading of {{ $reading->read_on->format('j M Y') }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @can('utilities.create')
                <div class="card">
                    <h3 class="sub-title">Add a reading</h3>
                    <form method="POST" action="{{ route('utilities.readings.store', $meter) }}" class="details-form">
                        @csrf
                        <label class="field">
                            <span>Read on</span>
                            <input type="date" name="read_on" required max="{{ today()->toDateString() }}" value="{{ old('read_on', today()->toDateString()) }}">
                            @error('read_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Reading ({{ $meter->unit }})</span>
                            <input type="number" name="value" required min="0" step="0.01" inputmode="decimal" value="{{ old('value') }}" @if ($meter->latestReading) placeholder="Last: {{ $fmt($meter->latestReading->value) }}" @endif>
                            @error('value') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small>(optional)</small></span>
                            <input type="text" name="note" maxlength="255" value="{{ old('note') }}">
                            @error('note') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save reading</button>
                    </form>
                </div>
            @endcan
            @can('utilities.delete')
                <form method="POST" action="{{ route('utilities.destroy', $meter) }}" data-confirm="Remove the meter {{ $meter->name }} and all its readings?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this meter</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
