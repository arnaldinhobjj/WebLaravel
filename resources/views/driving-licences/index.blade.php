@extends('layouts.app')

@section('title', 'Driver checks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Driver checks</h2>
            <p class="page-sub">Anyone who drives for work has their licence checked with the DVLA every {{ \App\Models\DrivingLicenceCheck::CHECK_MONTHS }} months, or every {{ \App\Models\DrivingLicenceCheck::HIGH_POINTS_CHECK_MONTHS }} with {{ \App\Models\DrivingLicenceCheck::HIGH_POINTS }} or more penalty points. Anyone who has booked a pool vehicle in the last {{ \App\Http\Controllers\DrivingLicenceController::RECENT_BOOKING_DAYS }} days, or has one booked, is listed.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['invalid'] ?? 0) + ($counts['expired'] ?? 0) > 0])><span class="muted">Must not drive</span><strong>{{ ($counts['invalid'] ?? 0) + ($counts['expired'] ?? 0) }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['missing'] ?? 0) + ($counts['overdue'] ?? 0) > 0])><span class="muted">No check or overdue</span><strong>{{ ($counts['missing'] ?? 0) + ($counts['overdue'] ?? 0) }}</strong></div>
        <div class="card stat-card"><span class="muted">Due in {{ \App\Models\DrivingLicenceCheck::DUE_SOON_DAYS }} days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($drivers->isEmpty())
                <div class="empty-state"><p><strong>Nobody drives for work yet.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Driver</th><th>Licence</th><th>Points</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($drivers as $person)
                                <tr>
                                    <td><a href="{{ route('driving-licences.show', $person) }}">{{ $person->name }}</a></td>
                                    <td>{{ $person->lastDrivingLicenceCheck?->categories }}</td>
                                    <td class="nowrap">{{ $person->lastDrivingLicenceCheck?->points }}</td>
                                    <td class="nowrap">@include('driving-licences._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('driving_licences.edit')
            <aside class="ticket-sidebar">
                <form method="GET" action="{{ route('driving-licences.index') }}" class="card">
                    <h3 class="sub-title">Check someone else</h3>
                    <p class="muted small">For a driver who isn’t listed yet.</p>
                    <label class="field">
                        <span>Person</span>
                        <select name="person" required>
                            <option value="">Choose…</option>
                            @foreach ($people as $other)
                                <option value="{{ $other->id }}">{{ $other->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Open</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
