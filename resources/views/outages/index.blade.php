@extends('layouts.app')

@section('title', 'Service outages')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Service outages</h2>
            <p class="page-sub">What isn’t working right now, and what has gone down before. If something is down and it isn’t listed, report it: IT are told straight away and post updates here.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $downCount > 0])><span class="muted">Down now</span><strong>{{ $downCount }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $openCount > $downCount])><span class="muted">Slow or partly working</span><strong>{{ $openCount - $downCount }}</strong></div>
        <div class="card stat-card"><span class="muted">Services with outages, last {{ $windowDays }} days</span><strong>{{ $availability->count() }}</strong></div>
    </div>

    @php($reports = auth()->user()->can('outages.create'))
    <div @class(['ticket-layout' => $reports])>
        <div>
            <nav class="tabs" aria-label="Outages">
                <a href="{{ route('outages.index') }}" @class(['tab', 'is-active' => $tab === 'open']) @if ($tab === 'open') aria-current="page" @endif>Now ({{ $openCount }})</a>
                <a href="{{ route('outages.index', ['tab' => 'past']) }}" @class(['tab', 'is-active' => $tab === 'past']) @if ($tab === 'past') aria-current="page" @endif>Past</a>
            </nav>

            @if ($outages->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Everything is working, as far as IT know.' : 'No past outages.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Service</th><th>Impact</th><th>Started</th><th>{{ $tab === 'open' ? 'Latest' : 'Lasted' }}</th></tr></thead>
                        <tbody>
                            @foreach ($outages as $outage)
                                <tr>
                                    <td class="wide-cell">
                                        <a href="{{ route('outages.show', $outage) }}">{{ $outage->service }}</a>
                                        <div class="muted small">{{ $outage->summary }}</div>
                                    </td>
                                    <td>
                                        @if ($outage->status === 'dismissed')
                                            <span class="pill status-closed">Not an outage</span>
                                        @else
                                            <span @class(['pill', 'pill-fail' => $outage->impact === 'down', 'status-waiting' => $outage->impact === 'degraded'])>{{ $outage->impactLabel() }}</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">{{ $outage->started_at->format('j M Y H:i') }}</td>
                                    <td>
                                        @if ($tab === 'open')
                                            {{ $outage->latestUpdate?->body ?? 'No update yet' }}
                                            <div class="muted small">{{ \App\Models\ServiceOutage::durationLabel($outage->minutesBetween()) }} so far</div>
                                        @elseif ($outage->status === 'resolved')
                                            {{ \App\Models\ServiceOutage::durationLabel($outage->minutesBetween()) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">Last {{ $windowDays }} days</h3>
            @if ($availability->isEmpty())
                <p class="muted">No outages in the last {{ $windowDays }} days.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Service</th><th>Outages</th><th>Down for</th><th>Slow for</th><th>Up</th></tr></thead>
                        <tbody>
                            @foreach ($availability as $row)
                                <tr>
                                    <td>{{ $row['service'] }}</td>
                                    <td>{{ $row['count'] }}</td>
                                    <td>{{ $row['down'] ? \App\Models\ServiceOutage::durationLabel($row['down']) : '—' }}</td>
                                    <td>{{ $row['degraded'] ? \App\Models\ServiceOutage::durationLabel($row['degraded']) : '—' }}</td>
                                    <td>{{ number_format($row['percent'], 2) }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted small">Up is the share of the last {{ $windowDays }} days the service wasn’t down. Time spent slow or partly working doesn’t count against it.</p>
            @endif
        </div>

        @if ($reports)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('outages.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Report an outage</h3>
                    <label class="field">
                        <span>What isn’t working</span>
                        <input type="text" name="service" required maxlength="100" list="outage-services" value="{{ old('service') }}" @error('service') aria-invalid="true" @enderror>
                        <datalist id="outage-services">
                            @foreach ($services as $service)
                                <option value="{{ $service }}"></option>
                            @endforeach
                        </datalist>
                        @error('service') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <fieldset class="field">
                        <legend>How bad</legend>
                        @foreach (\App\Models\ServiceOutage::IMPACTS as $key => $label)
                            <label class="check"><input type="radio" name="impact" value="{{ $key }}" @checked(old('impact', 'down') === $key)> {{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <label class="field">
                        <span>What you see</span>
                        <textarea name="summary" rows="3" required maxlength="300" @error('summary') aria-invalid="true" @enderror>{{ old('summary') }}</textarea>
                        @error('summary') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Since</span>
                        <input type="datetime-local" name="started_at" required value="{{ old('started_at', now()->format('Y-m-d\TH:i')) }}" @error('started_at') aria-invalid="true" @enderror>
                        @error('started_at') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Report it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
