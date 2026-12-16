@extends('layouts.app')

@section('title', 'Compliance')

@php
    $needAttention = collect($figures)->where('attention', true)->count();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Compliance <x-icon name="shield" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                What is out of date or still open, as of {{ now()->format('j M Y, H:i') }}.
                @if ($needAttention > 0)
                    <strong class="text-danger">{{ $needAttention }} {{ str('area')->plural($needAttention) }} need attention.</strong>
                @else
                    <strong>All clear.</strong>
                @endif
            </p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('reports.scheduled') }}" class="btn"><x-icon name="inbox" :size="16" /> Email me this</a>
            <a href="{{ route('reports.compliance.export') }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <ul class="report-figures">
        @foreach ($figures as $figure)
            <li @class(['card', 'report-figure', 'needs-attention' => $figure['attention']])>
                <span class="report-figure-label">{{ $figure['label'] }}</span>
                <strong class="report-figure-value">{{ $figure['value'] === null ? '—' : number_format($figure['value']) }}</strong>
                <span class="muted small">{{ $figure['detail'] }}</span>
                @can($figure['permission'])
                    <a href="{{ route($figure['route'], $figure['params']) }}" class="small">Open the list <x-icon name="chevron-right" :size="14" /></a>
                @endcan
            </li>
        @endforeach
    </ul>

    <h3 class="sub-title">Last {{ count($trend['months']) }} months</h3>
    <div class="card table-scroll">
        <table class="access-table">
            <thead>
                <tr>
                    <th></th>
                    @foreach ($trend['months'] as $month)
                        <th class="num">{{ $month->format('M Y') }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($trend['rows'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        @foreach ($row['values'] as $value)
                            <td @class(['num', 'muted' => $value === 0])>{{ $value }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
