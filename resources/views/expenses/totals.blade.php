@extends('layouts.app')

@section('title', 'Expense totals')

@php $fmt = fn (int $cents): string => $cents > 0 ? \App\Models\PurchaseOrder::money($cents) : '—'; @endphp

@section('content')
    <a href="{{ route('expenses.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Expenses</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Expenses in {{ $month->format('F Y') }}</h2>
            <p class="page-sub">Approved expenses per person, by category, for payroll. The CSV lists each claim.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('expenses.totals', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn btn-sm" aria-label="Previous month"><x-icon name="arrow-left" :size="14" /></a>
            @if ($month->addMonth()->lte(today()))
                <a href="{{ route('expenses.totals', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn btn-sm" aria-label="Next month"><x-icon name="chevron-right" :size="14" /></a>
            @endif
            <a href="{{ route('expenses.totals.export', ['month' => $month->format('Y-m')]) }}" class="btn"><x-icon name="download" :size="16" /> CSV</a>
        </div>
    </div>

    @if ($rows->isEmpty())
        <div class="empty-state">
            <x-icon name="receipt" :size="28" />
            <p><strong>No approved expenses in {{ $month->format('F Y') }}.</strong></p>
        </div>
    @else
        @php $used = collect(\App\Models\ExpenseClaim::CATEGORIES)->filter(fn ($label, $category) => $rows->contains(fn ($row) => isset($row['byCategory'][$category]))); @endphp
        <div class="card table-scroll">
            <table class="access-table">
                <thead>
                    <tr>
                        <th>Person</th><th class="num">Claims</th>
                        @foreach ($used as $label) <th class="num">{{ $label }}</th> @endforeach
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['user']->name }}</td>
                            <td class="num">{{ $row['claims'] }}</td>
                            @foreach ($used as $category => $label) <td class="num">{{ $fmt($row['byCategory'][$category] ?? 0) }}</td> @endforeach
                            <td class="num"><strong>{{ $fmt($row['cents']) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>Everyone</th>
                        <th class="num">{{ $rows->sum('claims') }}</th>
                        @foreach ($used as $category => $label) <th class="num">{{ $fmt($rows->sum(fn ($row) => $row['byCategory'][$category] ?? 0)) }}</th> @endforeach
                        <th class="num">{{ $fmt($rows->sum('cents')) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
@endsection
