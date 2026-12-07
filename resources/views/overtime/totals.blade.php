@extends('layouts.app')

@section('title', 'Overtime totals')

@php $fmt = fn (float $hours): string => $hours > 0 ? \App\Models\OvertimeClaim::formatHours($hours) : '—'; @endphp

@section('content')
    <a href="{{ route('overtime.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Overtime</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Overtime in {{ $month->format('F Y') }}</h2>
            <p class="page-sub">Approved hours per person, by rate. <em>To pay</em> is the hours times the rate, for payroll.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('overtime.totals', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn btn-sm" aria-label="Previous month"><x-icon name="arrow-left" :size="14" /></a>
            @if ($month->addMonth()->lte(today()))
                <a href="{{ route('overtime.totals', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn btn-sm" aria-label="Next month"><x-icon name="chevron-right" :size="14" /></a>
            @endif
            <a href="{{ route('overtime.totals.export', ['month' => $month->format('Y-m')]) }}" class="btn"><x-icon name="download" :size="16" /> CSV</a>
        </div>
    </div>

    @if ($rows->isEmpty())
        <div class="empty-state">
            <x-icon name="clock" :size="28" />
            <p><strong>No approved overtime in {{ $month->format('F Y') }}.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead>
                    <tr>
                        <th>Person</th><th class="num">Claims</th>
                        @foreach (\App\Models\OvertimeClaim::RATES as $label) <th class="num">{{ $label }}</th> @endforeach
                        <th class="num">Hours</th><th class="num">To pay</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['user']->name }}</td>
                            <td class="num">{{ $row['claims'] }}</td>
                            @foreach (\App\Models\OvertimeClaim::RATES as $rate => $label) <td class="num">{{ $fmt($row['byRate'][$rate]) }}</td> @endforeach
                            <td class="num"><strong>{{ $fmt($row['hours']) }}</strong></td>
                            <td class="num">{{ $fmt($row['paid']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th>Everyone</th>
                        <th class="num">{{ $rows->sum('claims') }}</th>
                        @foreach (\App\Models\OvertimeClaim::RATES as $rate => $label) <th class="num">{{ $fmt($rows->sum(fn ($row) => $row['byRate'][$rate])) }}</th> @endforeach
                        <th class="num">{{ $fmt($rows->sum('hours')) }}</th>
                        <th class="num">{{ $fmt($rows->sum('paid')) }}</th>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
@endsection
