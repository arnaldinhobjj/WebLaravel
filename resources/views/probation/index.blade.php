@extends('layouts.app')

@section('title', 'Probation')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Probation</h2>
            <p class="page-sub">
                @if ($seesAll)
                    Every new starter’s probation: a midpoint review, then an end review that passes it, extends it or ends it.
                @else
                    Your own probation and those of the people who report to you.
                @endif
            </p>
        </div>
    </div>

    @if ($tab === 'open')
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) > 0])><span class="muted">End review overdue</span><strong>{{ $counts['overdue'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">End review due in {{ \App\Models\Probation::FINAL_DUE_DAYS }} days</span><strong>{{ $counts['final_due'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Midpoint review due</span><strong>{{ $counts['midpoint_due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Probation">
        @foreach (\App\Http\Controllers\ProbationController::TABS as $key => $label)
            <a href="{{ route('probation.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            @if ($probations->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Nobody is in probation.' : 'No finished probations yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Person</th><th>Manager</th><th>Started</th><th>Midpoint</th><th>Ends</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($probations as $probation)
                                <tr>
                                    <td><a href="{{ route('probation.show', $probation) }}">{{ $probation->user->name }}</a></td>
                                    <td>{{ $probation->user->manager?->name ?? '—' }}</td>
                                    <td class="nowrap">{{ $probation->starts_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $probation->hasMidpointReview() ? 'Done' : $probation->midpoint_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $probation->ends_on->format('j M Y') }}</td>
                                    <td class="nowrap">@include('probation._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if ($newStarters->isNotEmpty())
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('probation.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Start a probation</h3>
                    <label class="field">
                        <span>Person</span>
                        <select name="user_id" required @error('user_id', 'probation') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($newStarters as $starter)
                                <option value="{{ $starter->id }}" @selected((int) old('user_id') === $starter->id)>{{ $starter->name }}@if ($starter->started_on) (started {{ $starter->started_on->format('j M Y') }})@endif</option>
                            @endforeach
                        </select>
                        @error('user_id', 'probation') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Starts on</span>
                        <input type="date" name="starts_on" required value="{{ old('starts_on', today()->toDateString()) }}" @error('starts_on', 'probation') aria-invalid="true" @enderror>
                        @error('starts_on', 'probation') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Length in months</span>
                        <input type="number" name="months" required min="1" max="{{ \App\Models\Probation::MAX_MONTHS }}" value="{{ old('months', \App\Models\Probation::MONTHS) }}" @error('months', 'probation') aria-invalid="true" @enderror>
                        @error('months', 'probation') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Start probation</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
