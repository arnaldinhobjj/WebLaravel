@extends('layouts.app')

@section('title', "Leave balances {$year}")

@section('content')
    <a href="{{ route('leave.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Leave</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Leave balances {{ $year }}</h2>
            <p class="page-sub">Working days, Monday to Friday, out of {{ \App\Models\LeaveRequest::ANNUAL_ALLOWANCE }} days of annual leave each. Leave over New Year counts in the year each day falls in.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('leave.balances', ['year' => $year - 1]) }}" class="btn" aria-label="{{ $year - 1 }}"><x-icon name="arrow-left" :size="16" /></a>
            @if ($year < today()->year + 1)
                <a href="{{ route('leave.balances', ['year' => $year + 1]) }}" class="btn" aria-label="{{ $year + 1 }}"><x-icon name="chevron-right" :size="16" /></a>
            @endif
            <a href="{{ route('leave.balances.export', ['year' => $year]) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Person</th><th class="num">Annual taken</th><th class="num">Waiting</th><th class="num">Left</th><th class="num">Sick days</th></tr></thead>
            <tbody>
                @foreach ($balances as $row)
                    <tr>
                        <td>{{ $row['user']->name }}</td>
                        <td class="num">{{ $row['taken'] }}</td>
                        <td class="num">{{ $row['waiting'] ?: '—' }}</td>
                        <td class="num"><strong @class(['variance-down' => $row['left'] < 0])>{{ $row['left'] }}</strong></td>
                        <td class="num">{{ $row['sick'] ?: '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
