@extends('layouts.app')

@section('title', 'Alarm activations')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Alarm activations</h2>
            <p class="page-sub">Each time an intruder alarm went off, why, and who attended. The police count false alarms, set-offs by staff and faults against a site over a year; {{ \App\Models\AlarmActivation::FALSE_LIMIT }} or more puts their response at risk.</p>
        </div>
        @can('alarms.create')
            <div class="page-head-actions">
                <a href="{{ route('alarms.create') }}" class="btn btn-primary">Record an activation</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">This month</span>
            <strong>{{ $thisMonth }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $unknown > 0])>
            <span class="muted">Cause not known yet</span>
            <strong>{{ $unknown }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $atRisk->isNotEmpty()]) id="at-risk">
            <span class="muted">Police response at risk</span>
            <strong>{{ $atRisk->isEmpty() ? 'None' : $atRisk->map(fn ($row) => $row['building']->name.' ('.$row['count'].')')->implode(', ') }}</strong>
        </div>
    </div>

    <form method="GET" action="{{ route('alarms.index') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Building</span>
            <select name="building">
                <option value="">All</option>
                @foreach ($buildings as $choice)
                    <option value="{{ $choice->id }}" @selected($building?->id === $choice->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field-inline">
            <span>Cause</span>
            <select name="cause">
                <option value="">All</option>
                @foreach (\App\Models\AlarmActivation::CAUSES as $key => $label)
                    <option value="{{ $key }}" @selected($cause === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Filter</button></noscript>
    </form>

    @if ($activations->isEmpty())
        <div class="empty-state"><p><strong>No alarm activations{{ $building || $cause ? ' match' : ' recorded yet' }}.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Went off</th><th>Building</th><th>Cause</th><th>Attended</th><th>Police</th><th>Reset</th><th></th></tr></thead>
                <tbody>
                    @foreach ($activations as $activation)
                        <tr>
                            <td class="nowrap">{{ $activation->activated_at->format('D j M Y, H:i') }}</td>
                            <td>{{ $activation->building?->name }} @if ($activation->zone) <div class="muted small">{{ $activation->zone }}</div> @endif</td>
                            <td class="wide-cell"><span @class(['pill', 'pill-fail' => $activation->cause === 'intruder', 'status-closed' => $activation->cause === 'test'])>{{ $activation->causeLabel() }}</span> @if ($activation->notes) <div class="muted small">{{ $activation->notes }}</div> @endif</td>
                            <td>
                                @if ($activation->attended_at)
                                    {{ $activation->attendedBy?->name ?? 'Someone' }} <div class="muted small">after {{ $activation->responseMinutes() }} min</div>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>{{ $activation->police_called ? 'Called'.($activation->police_reference ? ' · '.$activation->police_reference : '') : '—' }}</td>
                            <td class="nowrap">{{ $activation->reset_at?->format('H:i') ?? '—' }}</td>
                            <td>
                                @if ($me->hasPermission('alarms.edit') || $activation->recorded_by_id === $me->id)
                                    <a href="{{ route('alarms.edit', $activation) }}" class="btn btn-sm">Edit</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $activations->links() }}
    @endif
@endsection
