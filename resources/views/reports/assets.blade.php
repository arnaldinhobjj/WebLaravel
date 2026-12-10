@extends('layouts.app')

@section('title', 'Assets')

@php
    $money = fn (int $cents): string => \App\Models\PurchaseOrder::money($cents);
    $kept = fn (array $row): string => $row['cost_cents'] > 0 ? round($row['book_cents'] / $row['cost_cents'] * 100).'%' : '—';
    $signed = fn (int $cents): string => ($cents < 0 ? '−' : '+').$money(abs($cents));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Assets <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Equipment still in use or in store, as of {{ now()->format('j M Y') }}. Book value is written off in a straight line over each category’s useful life (or the item’s own), down to what it will still be worth at the end.</p>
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

    <h3 class="sub-title" id="depreciation">Depreciation in {{ $year }}</h3>
    <form method="GET" action="{{ route('reports.assets') }}#depreciation" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Year</span>
            <select name="year">
                @foreach ($years as $choice)
                    <option value="{{ $choice }}" @selected($choice === $year)>{{ $choice }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Show</button></noscript>
    </form>
    <p class="muted small">What was on the books at the end of {{ $year - 1 }}, what was bought, written off and disposed of in {{ $year }}, and what is left {{ $closesOn->isToday() ? 'today' : 'at the end of the year' }}. Retired equipment counts until the day it was disposed of.@if ($undated > 0) {{ $undated }} retired {{ Str::plural('item', $undated) }} without a disposal date {{ $undated === 1 ? 'is' : 'are' }} left out.@endif</p>
    @if ($schedule->isEmpty())
        <div class="empty-state"><p><strong>Nothing with a cost was on the books in {{ $year }}.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Category</th><th class="num">31 Dec {{ $year - 1 }}</th><th class="num">Bought</th><th class="num">Written off</th><th class="num">Disposed of</th><th class="num">{{ $closesOn->format('j M Y') }}</th></tr></thead>
                <tbody>
                    @foreach ($schedule as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="num nowrap">{{ $money($row['opening']) }}</td>
                            <td class="num nowrap">{{ $money($row['additions']) }}</td>
                            <td class="num nowrap">{{ $money($row['charge']) }}</td>
                            <td class="num nowrap">{{ $money($row['disposals']) }}</td>
                            <td class="num nowrap">{{ $money($row['closing']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>Total</th><th class="num nowrap">{{ $money($scheduleTotals['opening']) }}</th><th class="num nowrap">{{ $money($scheduleTotals['additions']) }}</th><th class="num nowrap">{{ $money($scheduleTotals['charge']) }}</th><th class="num nowrap">{{ $money($scheduleTotals['disposals']) }}</th><th class="num nowrap">{{ $money($scheduleTotals['closing']) }}</th></tr></tfoot>
            </table>
        </div>
    @endif

    @if ($disposed->isNotEmpty())
        <h3 class="sub-title">Disposed of in {{ $year }}</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Equipment</th><th>Disposed of</th><th class="num">Book value</th><th class="num">Proceeds</th><th class="num">Gain or loss</th></tr></thead>
                <tbody>
                    @foreach ($disposed as $item)
                        <tr>
                            <td>@can('equipment.view')<a href="{{ route('equipment.show', $item) }}">{{ $item->label() }}</a>@else{{ $item->label() }}@endcan</td>
                            <td class="nowrap">{{ $item->disposed_on->format('j M Y') }}</td>
                            <td class="num nowrap">{{ $money($item->bookValueCents($item->disposed_on)) }}</td>
                            <td class="num nowrap">{{ $money($item->disposal_cents ?? 0) }}</td>
                            <td class="num nowrap">{{ $signed($item->disposalGainCents()) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th colspan="4">Total</th><th class="num nowrap">{{ $signed((int) $disposed->sum(fn ($item) => $item->disposalGainCents())) }}</th></tr></tfoot>
            </table>
        </div>
    @endif
@endsection
