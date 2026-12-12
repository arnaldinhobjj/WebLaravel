@extends('layouts.app')

@section('title', 'Emergency lighting')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Emergency lighting</h2>
            <p class="page-sub">Every emergency light gets a short flick test each month and a full 3-hour test each year. Record a whole round at once, then follow up any that failed.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) > 0])><span class="muted">Failed</span><strong>{{ $counts['failed'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) > 0])><span class="muted">Overdue or never tested</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['never'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Due soon</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Emergency lighting">
        @foreach (\App\Http\Controllers\EmergencyLightingController::TABS as $key => $label)
            <a href="{{ route('emergency-lighting.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('emergency-lighting.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search emergency lights</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Reference or place" autocomplete="off">
                </label>
            </form>
            @if ($lights->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every light is tested and in date.' : 'No emergency lights here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Ref</th><th>Where</th><th>Kind</th><th>Last annual test</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($lights as $light)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('emergency-lighting.show', $light) }}">{{ $light->reference }}</a></td>
                                    <td>{{ $light->place() }}</td>
                                    <td>{{ \App\Models\EmergencyLight::KINDS[$light->kind] ?? $light->kind }}</td>
                                    <td class="nowrap">{{ $light->lastAnnualTest?->tested_on->format('j M Y') ?? '—' }}</td>
                                    <td class="nowrap">@include('emergency-lighting._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('fire_safety.edit')
            <aside class="ticket-sidebar">
                @if ($roundLights->isNotEmpty())
                    <form method="POST" action="{{ route('emergency-lighting.rounds.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a test round</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="tested_on" required max="{{ today()->toDateString() }}" value="{{ old('tested_on', today()->toDateString()) }}" @error('tested_on', 'round') aria-invalid="true" @enderror>
                                @error('tested_on', 'round') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Test</span>
                                <select name="kind" class="select-long">
                                    @foreach (\App\Models\EmergencyLightTest::KINDS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('kind', 'monthly') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <label class="field">
                            <span>Lights in</span>
                            <select name="building_id">
                                <option value="">Every building</option>
                                @foreach ($buildings as $building)
                                    <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <fieldset class="field check-list round-list">
                            <legend>Tick any that didn’t light</legend>
                            @foreach ($roundLights as $light)
                                <label class="check"><input type="checkbox" name="failed[]" value="{{ $light->id }}" @checked(in_array((string) $light->id, array_map('strval', old('failed', [])), true))> <span>{{ $light->reference }} <small>{{ $light->place() }}</small></span></label>
                            @endforeach
                            @error('failed', 'round') <p class="field-error">{{ $message }}</p> @enderror
                        </fieldset>
                        <label class="field">
                            <span>What was wrong <small class="muted">(for any that failed)</small></span>
                            <input type="text" name="notes" maxlength="300" value="{{ old('notes') }}" @error('notes', 'round') aria-invalid="true" @enderror>
                            @error('notes', 'round') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save round</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('emergency-lighting.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a light</h3>
                    @include('emergency-lighting._fields', ['light' => null])
                    <button type="submit" class="btn">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
