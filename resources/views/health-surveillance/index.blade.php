@extends('layouts.app')

@section('title', 'Health surveillance')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Health surveillance</h2>
            <p class="page-sub">Who needs regular health checks because of their work (noise, skin or breathing hazards, vibrating tools, night work), the outcome of each check and when the next is due. Outcomes are confidential: only HR can see this page.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['refer'] ?? 0) > 0])><span class="muted">Referrals to follow up</span><strong>{{ $counts['refer'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never checked</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
        <div class="card stat-card"><span class="muted">Due in {{ \App\Models\HealthSurveillanceEnrolment::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
    </div>

    <nav class="tabs" aria-label="Health surveillance">
        @foreach (\App\Http\Controllers\HealthSurveillanceController::TABS as $key => $label)
            <a href="{{ route('health-surveillance.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            @if ($enrolments->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' ? 'Every check is in date.' : 'Nobody is enrolled yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Person</th><th>Check</th><th>Last outcome</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($enrolments as $enrolment)
                                <tr>
                                    <td><a href="{{ route('health-surveillance.show', $enrolment->user_id) }}">{{ $enrolment->user->name }}</a> @if ($enrolment->user->job_title) <div class="muted small">{{ $enrolment->user->job_title }}</div> @endif</td>
                                    <td>{{ \App\Models\HealthSurveillanceCheck::kindLabel($enrolment->kind) }}</td>
                                    <td>{{ $enrolment->lastCheck() ? \App\Models\HealthSurveillanceCheck::OUTCOMES[$enrolment->lastCheck()->outcome] ?? '' : '—' }}</td>
                                    <td class="nowrap">@include('health-surveillance._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('health_surveillance.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('health-surveillance.enrolments.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Enrol someone</h3>
                    <label class="field">
                        <span>Person</span>
                        <select name="user_id" required>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((int) old('user_id') === $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Check</span>
                        <select name="kind" class="select-long" @error('kind', 'enrol') aria-invalid="true" @enderror>
                            @foreach (\App\Models\HealthSurveillanceCheck::KINDS as $value => $kind)
                                <option value="{{ $value }}" @selected(old('kind') === $value)>{{ $kind['label'] }} (every {{ $kind['months'] }} months)</option>
                            @endforeach
                        </select>
                        @error('kind', 'enrol') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Why <small class="muted">(optional, e.g. works in the compressor room)</small></span>
                        <input type="text" name="reason" maxlength="200" value="{{ old('reason') }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Enrol</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
