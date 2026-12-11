@extends('layouts.app')

@section('title', 'Carbon')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Carbon</h2>
            <p class="page-sub">Greenhouse gas emissions from {{ $from->format('j M Y') }} to {{ $to->format('j M Y') }}, worked out from meter readings, fleet fuel, refrigerant top-ups, waste collections and business mileage, using the UK government’s {{ $factorsYear }} conversion factors. Only what’s been recorded counts.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('reports.carbon.export', ['period' => $period]) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.carbon') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Period</span>
            <select name="period">
                @foreach ($periods as $key => $label)
                    <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Show</button></noscript>
    </form>

    @php($tonnes = fn (float $value): string => number_format($value, $value < 10 ? 2 : 1))
    @php($plain = fn (float $value, int $places): string => rtrim(rtrim(number_format($value, $places), '0'), '.'))
    <ul class="report-figures">
        <li class="card report-figure">
            <span class="report-figure-label">Total</span>
            <strong class="report-figure-value">{{ $tonnes($total) }} t</strong>
            <span class="muted small">CO2 equivalent</span>
        </li>
        @foreach (\App\Services\CarbonFootprint::SCOPES as $scope => $label)
            <li class="card report-figure">
                <span class="report-figure-label">{{ $label }}</span>
                <strong class="report-figure-value">{{ $tonnes($scopes[$scope]) }} t</strong>
                <span class="muted small">{{ $total > 0 ? round(100 * $scopes[$scope] / $total) : 0 }}% of the total</span>
            </li>
        @endforeach
    </ul>

    <h3 class="sub-title">By source</h3>
    @if ($rows === [])
        <div class="empty-state"><p><strong>Nothing recorded in this period.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Scope</th><th>Source</th><th>Amount</th><th>kg CO2e per unit</th><th>Tonnes CO2e</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['scope'] }}</td>
                            <td>{{ $row['source'] }}</td>
                            <td class="nowrap">{{ $plain($row['amount'], 2) }} {{ $row['unit'] }}</td>
                            <td>{{ $plain($row['factor'], 5) }}</td>
                            <td>{{ $tonnes($row['kg'] / 1000) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($notCounted !== [])
        <div class="notice notice-warning">
            <p><strong>Not counted:</strong></p>
            <ul>
                @foreach ($notCounted as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <h3 class="sub-title">By month</h3>
    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Month</th><th>Scope 1</th><th>Scope 2</th><th>Scope 3</th><th>Total</th></tr></thead>
            <tbody>
                @foreach ($months as $month => $byScope)
                    <tr>
                        <td class="nowrap">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->format('M Y') }}</td>
                        <td>{{ $tonnes($byScope[1]) }}</td>
                        <td>{{ $tonnes($byScope[2]) }}</td>
                        <td>{{ $tonnes($byScope[3]) }}</td>
                        <td><strong>{{ $tonnes(array_sum($byScope)) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted small">Use between meter readings is spread evenly over the days between them. Fleet cars are counted as petrol and other vehicles as diesel. Refrigerant topped up is counted as leaked, at its GWP. Business mileage counts claims waiting or approved. The factors are set in config/fortvale.php.</p>
@endsection
