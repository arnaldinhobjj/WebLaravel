@extends('layouts.app')

@section('title', 'Space use')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Space use</h2>
            <p class="page-sub">{{ $from->format('j M') }} to {{ $to->format('j M Y') }}: {{ $workdays }} working days. Desks count a booking as a day’s use; rooms count the hours booked between {{ sprintf('%02d:00', \App\Http\Controllers\SpaceReportController::DAY_STARTS) }} and {{ sprintf('%02d:00', \App\Http\Controllers\SpaceReportController::DAY_ENDS) }}.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('reports.space.export', ['weeks' => $weeks]) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.space') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Over the last</span>
            <select name="weeks">
                @foreach (\App\Http\Controllers\SpaceReportController::PERIODS as $option)
                    <option value="{{ $option }}" @selected($weeks === $option)>{{ $option }} weeks</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Show</button></noscript>
    </form>

    <ul class="report-figures">
        <li class="card report-figure">
            <span class="report-figure-label">Desks used</span>
            <strong class="report-figure-value">{{ $deskPercent }}%</strong>
            <span class="muted small">of {{ $deskCount }} {{ Str::plural('desk', $deskCount) }} on working days</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">Busiest day</span>
            <strong class="report-figure-value">{{ $peak ? $peak['booked'].' of '.$deskCount : '—' }}</strong>
            <span class="muted small">{{ $peak ? 'desks booked on '.$peak['day']->format('D j M') : 'No desks booked' }}</span>
        </li>
        <li @class(['card', 'report-figure', 'needs-attention' => $neverBooked->isNotEmpty() && $deskCount > 0])>
            <span class="report-figure-label">Never booked</span>
            <strong class="report-figure-value">{{ $neverBooked->count() }}</strong>
            <span class="muted small">{{ Str::plural('desk', $neverBooked->count()) }} nobody used</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">Rooms used</span>
            <strong class="report-figure-value">{{ $roomPercent }}%</strong>
            <span class="muted small">of the working day</span>
        </li>
    </ul>

    <h3 class="sub-title">By weekday</h3>
    <div class="card" id="weekdays">
        @php $busiest = max(1, $byWeekday->max('desks'), $byWeekday->max('people')); @endphp
        <ul class="dashboard-bars">
            @foreach ($byWeekday as $row)
                <li class="dashboard-bar">
                    <span class="dashboard-bar-label">{{ $row['label'] }}</span>
                    <span class="dashboard-bar-track"><span class="dashboard-bar-fill" style="width: {{ round($row['desks'] / $busiest * 100, 1) }}%"></span></span>
                    <span class="dashboard-bar-value">{{ rtrim(rtrim(number_format($row['desks'], 1), '0'), '.') }}</span>
                </li>
            @endforeach
        </ul>
        <p class="muted small">Desks booked on an average day. People who said they’d be in the office: {{ $byWeekday->map(fn ($row) => Str::substr($row['label'], 0, 3).' '.rtrim(rtrim(number_format($row['people'], 1), '0'), '.'))->implode(', ') }}.</p>
    </div>

    @if ($rooms->isNotEmpty())
        <h3 class="sub-title">When rooms are busy</h3>
        <div class="card table-scroll heat-card" id="room-heat">
            <table class="heat-map">
                <caption class="sr-only">Share of meeting-room time booked, by weekday and hour</caption>
                <thead><tr><th scope="col"><span class="sr-only">Weekday</span></th>@foreach (range(\App\Http\Controllers\SpaceReportController::DAY_STARTS, \App\Http\Controllers\SpaceReportController::DAY_ENDS - 1) as $hour)<th scope="col">{{ sprintf('%02d', $hour) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($roomHeat as $iso => $byHour)
                        <tr>
                            <th scope="row">{{ Str::substr(\App\Http\Controllers\SpaceReportController::WEEKDAYS[$iso], 0, 3) }}</th>
                            @foreach ($byHour as $hour => $percent)
                                <td @class(['is-hot' => $percent >= 60]) style="--heat: {{ min(100, $percent) / 100 }}" title="{{ \App\Http\Controllers\SpaceReportController::WEEKDAYS[$iso] }} {{ sprintf('%02d:00', $hour) }}: {{ $percent }}% booked">{{ $percent }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted small">Percent of meeting-room time booked, on average, for each hour of each weekday.</p>
        </div>
    @endif

    @if ($deskHeat->isNotEmpty())
        <h3 class="sub-title">Which desks are used on which days</h3>
        <div class="card table-scroll heat-card" id="desk-heat">
            <table class="heat-map">
                <caption class="sr-only">Share of each weekday each desk was booked</caption>
                <thead><tr><th scope="col">Desk</th>@foreach (\App\Http\Controllers\SpaceReportController::WEEKDAYS as $label)<th scope="col">{{ Str::substr($label, 0, 3) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($deskHeat as $row)
                        <tr>
                            <th scope="row">{{ $row['desk']->code }}@if ($row['desk']->building) <span class="muted small">{{ $row['desk']->building->name }}</span>@endif</th>
                            @foreach ($row['cells'] as $iso => $percent)
                                <td @class(['is-hot' => $percent >= 60]) style="--heat: {{ min(100, $percent) / 100 }}" title="{{ $row['desk']->code }} on {{ \App\Http\Controllers\SpaceReportController::WEEKDAYS[$iso] }}s: booked {{ $percent }}% of the time">{{ $percent }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted small">Percent of each weekday in the period that the desk was booked.</p>
        </div>
    @endif

    <h3 class="sub-title">Desks by building</h3>
    @if ($desksByBuilding->isEmpty())
        <div class="empty-state"><p><strong>No desks to book.</strong></p></div>
    @else
        <div class="card table-scroll" id="desks">
            <table class="access-table">
                <thead><tr><th>Building</th><th class="num">Desks</th><th class="num">Days booked</th><th class="num">Use</th></tr></thead>
                <tbody>
                    @foreach ($desksByBuilding as $row)
                        <tr><td>{{ $row['label'] }}</td><td class="num">{{ $row['desks'] }}</td><td class="num">{{ $row['bookings'] }}</td><td class="num">{{ $row['percent'] }}%</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($neverBooked->isNotEmpty())
            <p class="muted small">Never booked: {{ $neverBooked->map(fn ($desk) => $desk->code)->implode(', ') }}.</p>
        @endif
    @endif

    <h3 class="sub-title">Meeting rooms</h3>
    @if ($rooms->isEmpty())
        <div class="empty-state"><p><strong>No meeting rooms.</strong></p></div>
    @else
        <div class="card table-scroll" id="rooms">
            <table class="access-table">
                <thead><tr><th>Room</th><th>Building</th><th class="num">Seats</th><th class="num">Bookings</th><th class="num">Hours</th><th class="num">Use</th></tr></thead>
                <tbody>
                    @foreach ($rooms as $row)
                        <tr>
                            <td>{{ $row['room']->name }}</td>
                            <td>{{ $row['room']->building?->name ?? '—' }}</td>
                            <td class="num">{{ $row['room']->capacity ?? '—' }}</td>
                            <td class="num">{{ $row['bookings'] }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($row['hours'], 1), '0'), '.') }}</td>
                            <td class="num">{{ $row['percent'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
