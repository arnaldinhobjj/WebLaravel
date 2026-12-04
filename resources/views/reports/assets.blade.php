@extends('layouts.app')

@section('title', 'Assets')

@php
    $money = fn (int $cents): string => \App\Models\PurchaseOrder::money($cents);
    $kept = fn (array $row): string => $row['cost_cents'] > 0 ? round($row['book_cents'] / $row['cost_cents'] * 100).'%' : '—';
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Assets <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Equipment still in use or in store, as of {{ now()->format('j M Y') }}. Book value is written off in a straight line over each category’s useful life.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('reports.assets.export') }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <ul class="report-figures">
        <li class="card report-figure">
            <span class="report-figure-label">Equipment</span>
            <strong class="report-figure-value">{{ number_format($totals['count']) }}</strong>
            <span class="muted small">{{ $retired }} retired not counted</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">Cost</span>
            <strong class="report-figure-value">{{ $money($totals['cost_cents']) }}</strong>
            <span class="muted small">{{ $totals['unpriced'] > 0 ? $totals['unpriced'].' without a cost or purchase date' : 'Everything has a cost' }}</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">Book value</span>
            <strong class="report-figure-value">{{ $money($totals['book_cents']) }}</strong>
            <span class="muted small">{{ $kept($totals) }} of cost</span>
        </li>
        <li @class(['card', 'report-figure', 'needs-attention' => $writtenOff->isNotEmpty()])>
            <span class="report-figure-label">Written off</span>
            <strong class="report-figure-value">{{ $writtenOff->count() }}</strong>
            <span class="muted small">past their useful life, still here</span>
        </li>
    </ul>

    @foreach (['byCategory' => 'By category', 'byBuilding' => 'By building'] as $group => $heading)
        <h3 class="sub-title">{{ $heading }}</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>{{ $group === 'byCategory' ? 'Category' : 'Building' }}</th>@if ($group === 'byCategory')<th class="num">Useful life</th>@endif<th class="num">Items</th><th class="num">Cost</th><th class="num">Book value</th><th class="num">Left</th></tr></thead>
                <tbody>
                    @foreach ($$group as $row)
                        <tr>
                            <td>
                                @if ($group === 'byBuilding' && $row['building'])
                                    @can('buildings.view')<a href="{{ route('buildings.show', $row['building']) }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endcan
                                @else
                                    {{ $row['label'] }}
                                @endif
                            </td>
                            @if ($group === 'byCategory')<td class="num nowrap">{{ $row['life'] ? $row['life'].' years' : '—' }}</td>@endif
                            <td class="num">{{ $row['count'] }}@if ($row['unpriced'] > 0) <small class="muted" title="Without a cost or purchase date">({{ $row['unpriced'] }} unpriced)</small>@endif</td>
                            <td class="num nowrap">{{ $money($row['cost_cents']) }}</td>
                            <td class="num nowrap">{{ $money($row['book_cents']) }}</td>
                            <td class="num">{{ $kept($row) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>Total</th>@if ($group === 'byCategory')<th></th>@endif<th class="num">{{ $totals['count'] }}</th><th class="num nowrap">{{ $money($totals['cost_cents']) }}</th><th class="num nowrap">{{ $money($totals['book_cents']) }}</th><th class="num">{{ $kept($totals) }}</th></tr></tfoot>
            </table>
        </div>
    @endforeach

    @if ($writtenOff->isNotEmpty())
        <h3 class="sub-title">Written off, still here</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Equipment</th><th>Bought</th><th class="num">Cost</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($writtenOff as $item)
                        <tr>
                            <td>@can('equipment.view')<a href="{{ route('equipment.show', $item) }}">{{ $item->label() }}</a>@else{{ $item->label() }}@endcan</td>
                            <td class="nowrap">{{ $item->purchased_on->format('j M Y') }}</td>
                            <td class="num nowrap">{{ $money($item->purchase_cost_cents) }}</td>
                            <td>{{ $item->statusLabel() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
