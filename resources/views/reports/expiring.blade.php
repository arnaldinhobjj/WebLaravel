@extends('layouts.app')

@section('title', 'Expiring soon')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Expiring soon</h2>
            <p class="page-sub">Certificates, contracts, insurance, licences, training and permits that run out in the next {{ $days }} days, from the registers you can see. Anything that has already run out with nothing to replace it shows at the top.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('reports.expiring.export', array_filter(['days' => $days, 'source' => $source])) }}" class="btn"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.expiring') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Within</span>
            <select name="days">
                @foreach (\App\Services\ExpiringSoon::WINDOWS as $window)
                    <option value="{{ $window }}" @selected($days === $window)>{{ $window }} days</option>
                @endforeach
            </select>
        </label>
        <label class="field-inline">
            <span>Register</span>
            <select name="source">
                <option value="">All</option>
                @foreach ($sources as $key => $info)
                    <option value="{{ $key }}" @selected($source === $key)>{{ $info['label'] }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Show</button></noscript>
    </form>

    <ul class="report-figures">
        <li class="card report-figure">
            <span class="report-figure-label">Already run out</span>
            <strong class="report-figure-value">{{ $expired }}</strong>
            <span class="muted small">still the one in force</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">Next 30 days</span>
            <strong class="report-figure-value">{{ $thisMonth }}</strong>
            <span class="muted small">run out by {{ today()->addDays(30)->format('j M') }}</span>
        </li>
        <li class="card report-figure">
            <span class="report-figure-label">In all</span>
            <strong class="report-figure-value">{{ $items->count() }}</strong>
            <span class="muted small">within {{ $days }} days</span>
        </li>
    </ul>

    @if ($items->isEmpty())
        <div class="empty-state"><p><strong>Nothing runs out in the next {{ $days }} days.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Runs out</th><th>What</th><th>Register</th><th>Detail</th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        @php($daysLeft = (int) today()->diffInDays($item['date'], false))
                        <tr>
                            <td class="nowrap">
                                {{ $item['date']->format('j M Y') }}<br>
                                <span class="due-badge {{ $daysLeft < 0 ? 'is-overdue' : ($daysLeft <= 7 ? 'is-due-today' : '') }}">{{ match (true) { $daysLeft < -1 => 'Ran out '.abs($daysLeft).' days ago', $daysLeft === -1 => 'Ran out yesterday', $daysLeft === 0 => 'Today', $daysLeft === 1 => 'Tomorrow', default => 'In '.$daysLeft.' days' } }}</span>
                            </td>
                            <td><a href="{{ $item['url'] }}">{{ $item['name'] }}</a></td>
                            <td>{{ \App\Services\ExpiringSoon::SOURCES[$item['source']]['label'] }}</td>
                            <td class="muted">{{ $item['detail'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <p class="muted small">Contracts and subscriptions that renew by themselves show when they next renew, so there’s time to give notice. Lapsed training is on the Training gaps report; lapsed insurance drops off after {{ \App\Services\ExpiringSoon::LAPSED_INSURANCE_DAYS }} days.</p>
@endsection
