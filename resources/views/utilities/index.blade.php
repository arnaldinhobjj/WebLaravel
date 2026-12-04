@extends('layouts.app')

@section('title', 'Utilities')

@php
    $fmt = fn (float $value): string => \App\Models\Meter::formatNumber($value);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Utilities <x-icon name="gauge" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                Electricity, gas and water meters and how much each uses a day.
                @if ($overdue > 0) <strong class="text-danger">{{ $overdue }} {{ str('reading')->plural($overdue) }} overdue.</strong> @endif
                @if ($unusual > 0) <strong class="text-danger">{{ $unusual }} unusually high.</strong> @endif
            </p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('utilities.export', array_filter($filters)) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
            @can('utilities.edit')
                <a href="{{ route('utilities.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New meter</a>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('utilities.index') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Utility</span>
            <select name="utility">
                <option value="">All</option>
                @foreach (\App\Models\Meter::UTILITIES as $value => $utility)
                    <option value="{{ $value }}" @selected($filters['utility'] === $value)>{{ $utility['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label class="field-inline">
            <span>Building</span>
            <select name="building">
                <option value="">Any</option>
                @foreach ($buildings as $choice)
                    <option value="{{ $choice->id }}" @selected($filters['building'] === (string) $choice->id)>{{ $choice->label() }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Show</button></noscript>
    </form>

    @if ($meters->isEmpty())
        <div class="empty-state">
            <x-icon name="gauge" :size="28" />
            <p><strong>No meters yet.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Meter</th><th>Building</th><th>Last reading</th><th>Use per day</th><th>Next reading</th></tr></thead>
                <tbody>
                    @foreach ($meters as $meter)
                        @php $period = $lastPeriods[$meter->id]; @endphp
                        <tr>
                            <td>
                                <span class="utility-dot utility-{{ $meter->utility }}" title="{{ $meter->utilityLabel() }}"></span>
                                <a href="{{ route('utilities.show', $meter) }}"><strong>{{ $meter->name }}</strong></a>
                                <br><span class="muted small">{{ $meter->utilityLabel() }}{{ $meter->serial ? ' · '.$meter->serial : '' }}</span>
                            </td>
                            <td>{{ $meter->building?->label() ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($meter->latestReading)
                                    {{ $fmt($meter->latestReading->value) }} {{ $meter->unit }}<br><span class="muted small">{{ $meter->latestReading->read_on->format('j M Y') }}</span>
                                @else
                                    <span class="muted">None yet</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($period)
                                    {{ $fmt($period['per_day']) }} {{ $meter->unit }}
                                    @if ($period['unusual']) <span class="pill pill-fail">Unusually high</span> @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($meter->isReadingOverdue())
                                    <span class="pill pill-fail">Overdue · {{ $meter->nextReadingDue()->format('j M') }}</span>
                                @else
                                    {{ $meter->nextReadingDue()->isToday() ? 'Today' : $meter->nextReadingDue()->format('j M Y') }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
