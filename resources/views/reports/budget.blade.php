@extends('layouts.app')

@section('title', 'Budget vs actual')

@php
    $money = fn (?int $cents): string => $cents === null ? '—' : \App\Models\PurchaseOrder::money($cents);
    $under = fn (?int $cents): string => $cents === null ? '—' : ($cents < 0 ? \App\Models\PurchaseOrder::money(-$cents).' over' : \App\Models\PurchaseOrder::money($cents).' under');
    $states = ['over' => ['Over budget', 'pill-fail'], 'heading-over' => ['Heading over', 'status-waiting'], 'on-track' => ['On track', 'pill-pass'], 'none' => ['No budget', '']];
    $overCount = $rows->whereIn('state', ['over', 'heading-over'])->count();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Budget vs actual <x-icon name="chart" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Purchase orders approved in {{ $year }}, by the requester’s department and the month they were approved, against each department’s budget spread evenly over the year.@if ($year === (int) today()->format('Y')) {{ round($elapsed * 100) }}% of the year has gone.@endif</p>
        </div>
        <div class="page-head-actions">
            <form method="GET" action="{{ route('reports.budget') }}" data-auto-submit>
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
            <a href="{{ route('reports.budget.export', ['year' => $year]) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <ul class="report-figures">
        <li class="card report-figure">
            <span class="report-figure-label">Budget</span>
            <strong class="report-figure-value">{{ $money($totals['budget']) }}</strong>
            <span class="muted small">{{ $money($totals['budget_to_date']) }} to date</span>
        </li>
        <li @class(['card', 'report-figure', 'needs-attention' => $totals['budget'] > 0 && $totals['used'] > $totals['budget_to_date']])>
            <span class="report-figure-label">Used</span>
            <strong class="report-figure-value">{{ $money($totals['used']) }}</strong>
            <span class="muted small">{{ $under($totals['budget_to_date'] - $totals['used']) }} to date</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">Forecast</span>
            <strong class="report-figure-value">{{ $money($totals['forecast']) }}</strong>
            <span class="muted small">{{ $totals['forecast'] === null ? 'too early in the year' : 'at the rate so far' }}</span>
        </li>
        <li @class(['card', 'report-figure', 'needs-attention' => $overCount > 0])>
            <span class="report-figure-label">Over or heading over</span>
            <strong class="report-figure-value">{{ $overCount }}</strong>
            <span class="muted small">{{ Str::plural('department', $overCount) }}</span>
        </li>
    </ul>

    @if ($rows->isEmpty())
        <div class="empty-state"><p><strong>No budgets or approved orders in {{ $year }}.</strong></p>@can('budgets.edit')<p><a href="{{ route('budgets.index', ['year' => $year]) }}">Set budgets for {{ $year }}</a></p>@endcan</div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Department</th><th class="num">Budget</th><th class="num">Used</th><th class="num">Budget to date</th><th class="num">Under or over</th><th class="num">Forecast</th><th></th><th class="num" title="Approved expense claims and card spending, not counted against the budget">Expenses and cards</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="num nowrap">{{ $money($row['budget']) }}</td>
                            <td class="num nowrap">{{ $money($row['used']) }}</td>
                            <td class="num nowrap">{{ $money($row['budget_to_date']) }}</td>
                            <td class="num nowrap">{{ $under($row['variance']) }}</td>
                            <td class="num nowrap">{{ $money($row['forecast']) }}</td>
                            <td>@if ($row['state'] === 'none')<span class="muted small">No budget</span>@else<span class="pill {{ $states[$row['state']][1] }}">{{ $states[$row['state']][0] }}</span>@endif</td>
                            <td class="num nowrap">{{ $money($row['other']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>Total</th><th class="num nowrap">{{ $money($totals['budget']) }}</th><th class="num nowrap">{{ $money($totals['used']) }}</th><th class="num nowrap">{{ $money($totals['budget_to_date']) }}</th><th class="num nowrap">{{ $under($totals['budget_to_date'] - $totals['used']) }}</th><th class="num nowrap">{{ $money($totals['forecast']) }}</th><th></th><th class="num nowrap">{{ $money($totals['other']) }}</th></tr></tfoot>
            </table>
        </div>

        <h3 class="sub-title">By month</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Department</th>@foreach (range(1, 12) as $month)<th class="num">{{ \Illuminate\Support\Carbon::create($year, $month)->format('M') }}</th>@endforeach<th class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            @foreach ($row['months'] as $month => $cents)
                                <td class="num nowrap">{{ $month > $lastMonth ? '' : ($cents === 0 ? '—' : $money($cents)) }}</td>
                            @endforeach
                            <td class="num nowrap">{{ $money($row['used']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>Total</th>@foreach ($totals['months'] as $month => $cents)<th class="num nowrap">{{ $month > $lastMonth ? '' : $money($cents) }}</th>@endforeach<th class="num nowrap">{{ $money($totals['used']) }}</th></tr></tfoot>
            </table>
        </div>
        <p class="muted small">Forecast is what’s been used so far scaled to the whole year; it starts once a month of the year has gone. Expenses and cards are approved expense claims and company card lines by the department’s people, shown for context only.</p>
    @endif
@endsection
