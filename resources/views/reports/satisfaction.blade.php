@extends('layouts.app')

@section('title', 'Ticket satisfaction')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Ticket satisfaction</h2>
            <p class="page-sub">How requesters rated their resolved tickets, from {{ $from->format('j M Y') }}.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('reports.satisfaction') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Over the last</span>
            <select name="months">
                @foreach (\App\Http\Controllers\SatisfactionReportController::PERIODS as $option)
                    <option value="{{ $option }}" @selected($months === $option)>{{ $option }} months</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Show</button></noscript>
    </form>

    @if ($overall['count'] === 0)
        <div class="empty-state"><p><strong>No ratings yet.</strong></p><p>Requesters can rate a ticket once it’s resolved.</p></div>
    @else
        <ul class="report-figures">
            <li class="card report-figure">
                <span class="report-figure-label">Rated good</span>
                <strong class="report-figure-value">{{ $overall['percent'] }}%</strong>
                <span class="muted small">of {{ $overall['count'] }} {{ Str::plural('rating', $overall['count']) }}</span>
            </li>
            <li @class(['card', 'report-figure', 'needs-attention' => $overall['poor'] > 0])>
                <span class="report-figure-label">Rated poor</span>
                <strong class="report-figure-value">{{ $overall['poor'] }}</strong>
                <span class="muted small">{{ Str::plural('ticket', $overall['poor']) }}</span>
            </li>
        </ul>

        <h3 class="sub-title">Month by month</h3>
        <div class="card">
            <ul class="dashboard-bars">
                @foreach ($byMonth as $row)
                    <li class="dashboard-bar">
                        <span class="dashboard-bar-label">{{ $row['label'] }}</span>
                        <span class="dashboard-bar-track"><span class="dashboard-bar-fill" style="width: {{ $row['percent'] ?? 0 }}%"></span></span>
                        <span class="dashboard-bar-value">{{ $row['percent'] === null ? '—' : $row['percent'].'% of '.$row['count'] }}</span>
                    </li>
                @endforeach
            </ul>
        </div>

        @foreach (['By assignee' => $byPerson, 'By category' => $byCategory] as $heading => $rows)
            <h3 class="sub-title">{{ $heading }}</h3>
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>{{ $heading === 'By assignee' ? 'Assignee' : 'Category' }}</th><th class="num">Ratings</th><th class="num">Good</th><th class="num">Poor</th><th class="num">Rated good</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="num">{{ $row['count'] }}</td><td class="num">{{ $row['good'] }}</td><td class="num">{{ $row['poor'] }}</td><td class="num">{{ $row['percent'] }}%</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach

        @if ($poor->isNotEmpty())
            <h3 class="sub-title">Latest poor ratings</h3>
            <ul class="card plain-list">
                @foreach ($poor as $ticket)
                    <li>
                        <a href="{{ route('tickets.show', $ticket) }}">#{{ $ticket->id }} {{ $ticket->subject }}</a>
                        <span class="muted small">· {{ $ticket->rated_at->format('j M') }} · {{ $names[$ticket->assignee_id] ?? 'Unassigned' }}</span>
                        @if ($ticket->satisfaction_note) <p class="small">“{{ $ticket->satisfaction_note }}”</p> @endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
@endsection
