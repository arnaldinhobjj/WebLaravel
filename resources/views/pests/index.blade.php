@extends('layouts.app')

@section('title', 'Pest control')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Pest control</h2>
            <p class="page-sub">Seen droppings, insects or a wasps’ nest? Report it here. Sightings stay open until facilities or the contractor deal with them.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $open->isNotEmpty()])>
            <span class="muted">Open sightings</span>
            <strong>{{ $open->count() }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $nextVisitOn?->isPast() && ! $nextVisitOn->isToday()])>
            <span class="muted">Next contractor visit</span>
            <strong>{{ $nextVisitOn ? $nextVisitOn->format('j M Y') : 'Not booked' }}</strong>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Open sightings</h3>
            @if ($open->isEmpty())
                <p class="muted">None.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Reported</th><th>Where</th><th>What</th><th>By</th>@can('pests.edit')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($open as $sighting)
                                <tr id="sighting-{{ $sighting->id }}">
                                    <td class="nowrap">{{ $sighting->created_at->format('j M, H:i') }}<br><span class="due-badge {{ $sighting->created_at->lt(now()->subDays(7)) ? 'is-overdue' : '' }}">{{ $sighting->created_at->diffForHumans(short: true) }}</span></td>
                                    <td>{{ $sighting->place() }}</td>
                                    <td class="wide-cell"><span class="pill pill-fail">{{ $sighting->pestLabel() }}</span>@if ($sighting->note) <br><span class="small">{{ $sighting->note }}</span>@endif</td>
                                    <td class="nowrap">{{ $sighting->reportedBy?->name ?? '—' }}</td>
                                    @can('pests.edit')
                                        <td>
                                            <details class="action-done">
                                                <summary class="link-btn small">Close</summary>
                                                <form method="POST" action="{{ route('pests.sightings.resolve', $sighting) }}" class="action-done-form">
                                                    @csrf
                                                    <input type="text" name="resolution" maxlength="300" required placeholder="What was done?" aria-label="What was done">
                                                    <button type="submit" class="btn btn-sm">Close</button>
                                                </form>
                                            </details>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @error('resolution') <p class="notice notice-warning">{{ $message }}</p> @enderror
            @endif

            <h3 class="sub-title">Contractor visits</h3>
            @if ($visits->isEmpty())
                <p class="muted">No visits logged yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Contractor</th><th>Findings</th><th>Next visit</th></tr></thead>
                        <tbody>
                            @foreach ($visits as $visit)
                                <tr>
                                    <td class="nowrap">{{ $visit->visited_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $visit->contractor }}</td>
                                    <td class="wide-cell">
                                        {{ $visit->findings ?? '' }}
                                        @if ($visit->sightings->isNotEmpty()) <br><span class="muted small">Closed {{ $visit->sightings->count() }} {{ str('sighting')->plural($visit->sightings->count()) }}</span> @endif
                                    </td>
                                    <td class="nowrap">{{ $visit->next_visit_on?->format('j M Y') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($resolved->isNotEmpty())
                <h3 class="sub-title">Recently closed</h3>
                <ul class="plain-list">
                    @foreach ($resolved as $sighting)
                        <li><strong>{{ $sighting->pestLabel() }}</strong>, {{ $sighting->place() }} · {{ $sighting->resolution }} <span class="muted small">({{ $sighting->resolvedBy?->name ?? '—' }}, {{ $sighting->resolved_at->format('j M') }})</span></li>
                    @endforeach
                </ul>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @can('pests.create')
                <form method="POST" action="{{ route('pests.sightings.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Report a sighting</h3>
                    <label class="field">
                        <span>What did you see?</span>
                        <select name="pest" required>
                            @foreach (\App\Models\PestSighting::PESTS as $value => $label)
                                <option value="{{ $value }}" @selected(old('pest') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Where exactly</span>
                        <input type="text" name="location" maxlength="120" required value="{{ old('location') }}" placeholder="e.g. Canteen, behind the fridge" @error('location', 'sighting') aria-invalid="true" @enderror>
                        @error('location', 'sighting') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small class="muted">(optional)</small></span>
                        <textarea name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
                    </label>
                    <button type="submit" class="btn btn-primary">Report it</button>
                </form>
            @endcan
            @can('pests.edit')
                <form method="POST" action="{{ route('pests.visits.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Log a contractor visit</h3>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="visited_on" required max="{{ today()->toDateString() }}" value="{{ old('visited_on', today()->toDateString()) }}" @error('visited_on', 'visit') aria-invalid="true" @enderror>
                        @error('visited_on', 'visit') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Contractor</span>
                        <input type="text" name="contractor" maxlength="120" required value="{{ old('contractor', $visits->first()?->contractor) }}">
                    </label>
                    <label class="field">
                        <span>Findings <small class="muted">(optional)</small></span>
                        <textarea name="findings" rows="3" maxlength="2000">{{ old('findings') }}</textarea>
                    </label>
                    @if ($open->isNotEmpty())
                        <fieldset class="field plain-fieldset">
                            <legend>Sightings dealt with</legend>
                            @foreach ($open as $sighting)
                                <label class="check"><input type="checkbox" name="sightings[]" value="{{ $sighting->id }}"> {{ $sighting->pestLabel() }}, {{ $sighting->place() }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                    <label class="field">
                        <span>Next visit <small class="muted">(optional)</small></span>
                        <input type="date" name="next_visit_on" value="{{ old('next_visit_on') }}" @error('next_visit_on', 'visit') aria-invalid="true" @enderror>
                        @error('next_visit_on', 'visit') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Log visit</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
