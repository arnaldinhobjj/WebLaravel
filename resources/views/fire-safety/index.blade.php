@extends('layouts.app')

@section('title', 'Fire safety')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Fire safety</h2>
            <p class="page-sub">The weekly fire alarm test, using a different call point each time, fire drills and the extinguisher register.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $nextTestDue === null || $nextTestDue->lt(today())])>
            <span class="muted">Weekly alarm test</span>
            @if ($nextTestDue === null)
                <strong>Never tested</strong>
            @elseif ($nextTestDue->lt(today()))
                <strong>Overdue since {{ $nextTestDue->format('j M') }}</strong>
            @else
                <strong>Next due {{ $nextTestDue->isToday() ? 'today' : $nextTestDue->format('D j M') }}</strong>
            @endif
            @if ($nextCallPoint) <small class="muted">Use {{ $nextCallPoint->label() }}</small> @endif
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $nextDrillDue === null || $nextDrillDue->lt(today())])>
            <span class="muted">Fire drill, every {{ \App\Models\FireDrill::EVERY_MONTHS }} months</span>
            @if ($nextDrillDue === null)
                <strong>No drill recorded</strong>
            @elseif ($nextDrillDue->lt(today()))
                <strong>Overdue since {{ $nextDrillDue->format('j M Y') }}</strong>
            @else
                <strong>Next due by {{ $nextDrillDue->format('j M Y') }}</strong>
            @endif
            @if ($drills->isNotEmpty()) <small class="muted">Last: {{ $drills->first()->held_at->format('j M Y') }}, out in {{ $drills->first()->evacuationTime() }}</small> @endif
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $extinguishersDue > 0])>
            <span class="muted">Extinguishers, serviced yearly</span>
            @if ($extinguishers->isEmpty())
                <strong>None on the register</strong>
            @elseif ($extinguishersDue > 0)
                <strong>{{ $extinguishersDue }} overdue a service</strong>
            @else
                <strong>All {{ $extinguishers->count() }} in date</strong>
            @endif
            <a href="#extinguishers" class="muted small">See the register</a>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Call points</h3>
            @if ($callPoints->isEmpty())
                <p class="muted">No call points yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Call point</th><th>Where</th><th>Last tested</th>@can('fire_safety.edit')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($callPoints as $point)
                                <tr @class(['is-next' => $nextCallPoint?->is($point)])>
                                    <td class="nowrap"><strong>{{ $point->code }}</strong> @if ($nextCallPoint?->is($point))<span class="pill status-open">Next</span>@endif</td>
                                    <td>{{ collect([$point->building?->name, $point->location])->filter()->implode(' · ') }}</td>
                                    <td class="nowrap">
                                        @if ($point->lastTest)
                                            {{ $point->lastTest->tested_at->format('j M Y') }}
                                            @unless ($point->lastTest->passed) <span class="pill pill-fail">Failed</span> @endunless
                                        @else
                                            <span class="muted">Never</span>
                                        @endif
                                    </td>
                                    @can('fire_safety.edit')
                                        <td class="nowrap">
                                            <form method="POST" action="{{ route('fire-safety.call-points.destroy', $point) }}" data-confirm="Remove call point {{ $point->code }} and its test history?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title" id="extinguishers">Extinguishers</h3>
            @if ($extinguishers->isEmpty())
                <p class="muted">No extinguishers on the register yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Extinguisher</th><th>Where</th><th>Service due</th>@can('fire_safety.edit')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($extinguishers as $extinguisher)
                                @php $state = $extinguisher->serviceState(); @endphp
                                <tr>
                                    <td class="nowrap"><strong>{{ $extinguisher->code }}</strong><br><small class="muted">{{ $extinguisher->typeName() }}</small></td>
                                    <td class="wide-cell">{{ collect([$extinguisher->building?->name, $extinguisher->location])->filter()->implode(' · ') }}</td>
                                    <td class="nowrap">
                                        @if ($extinguisher->last_serviced_on === null)
                                            <span class="pill pill-fail">Never serviced</span>
                                        @else
                                            {{ $extinguisher->serviceDueOn()->format('j M Y') }}
                                            @if ($state === 'overdue') <span class="pill pill-fail">Overdue</span> @elseif ($state === 'soon') <span class="pill status-waiting">Due</span> @endif
                                        @endif
                                    </td>
                                    @can('fire_safety.edit')
                                        <td class="nowrap"><div class="row-actions">
                                            <form method="POST" action="{{ route('fire-safety.extinguishers.serviced', $extinguisher) }}">
                                                @csrf
                                                <button type="submit" class="link-btn small" title="Mark as serviced today">Serviced</button>
                                            </form>
                                            <form method="POST" action="{{ route('fire-safety.extinguishers.destroy', $extinguisher) }}" data-confirm="Remove extinguisher {{ $extinguisher->code }} from the register?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </div></td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">Recent alarm tests</h3>
            @if ($recentTests->isEmpty())
                <p class="muted">No tests recorded yet.</p>
            @else
                <ul class="card plain-list padded-list">
                    @foreach ($recentTests as $test)
                        <li>
                            <strong>{{ $test->tested_at->format('D j M Y, H:i') }}</strong> · {{ $test->callPoint->code }}
                            @if ($test->passed) <span class="pill status-resolved">Passed</span> @else <span class="pill pill-fail">Failed</span> @endif
                            <span class="muted">{{ $test->note ? '· '.$test->note : '' }} · {{ $test->user?->name ?? 'someone' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif

            <h3 class="sub-title">Fire drills</h3>
            @if ($drills->isEmpty())
                <p class="muted">No drills recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>Where</th><th class="num">Everyone out in</th><th class="num">People</th><th>Notes</th></tr></thead>
                        <tbody>
                            @foreach ($drills as $drill)
                                <tr>
                                    <td class="nowrap">{{ $drill->held_at->format('j M Y, H:i') }}</td>
                                    <td>{{ $drill->building?->name ?? 'Whole site' }}</td>
                                    <td class="num nowrap">@if ($drill->isSlow())<span class="due-badge is-overdue">{{ $drill->evacuationTime() }}</span>@else{{ $drill->evacuationTime() }}@endif</td>
                                    <td class="num">{{ $drill->people_count ?? '—' }}</td>
                                    <td>{{ $drill->notes ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('fire_safety.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fire-safety.tests.store') }}" class="card" id="test">
                    @csrf
                    <h3 class="sub-title">Record the weekly test</h3>
                    <label class="field">
                        <span>Call point used</span>
                        <select name="fire_call_point_id" required>
                            @foreach ($callPoints as $point)
                                <option value="{{ $point->id }}" @selected((string) old('fire_call_point_id', $nextCallPoint?->id) === (string) $point->id)>{{ $point->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Result</span>
                        <select name="passed" required>
                            <option value="1" @selected(old('passed', '1') === '1')>Passed</option>
                            <option value="0" @selected(old('passed') === '0')>Failed</option>
                        </select>
                    </label>
                    <label class="field">
                        <span>Note <small>(needed if it failed)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. Sounder in the canteen quiet" @error('note') aria-invalid="true" @enderror>
                        @error('note') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary" @disabled($callPoints->isEmpty())>Record test</button>
                </form>

                <form method="POST" action="{{ route('fire-safety.drills.store') }}" class="card" id="drill">
                    @csrf
                    <h3 class="sub-title">Record a drill</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Day</span>
                            <input type="date" name="held_on" required max="{{ today()->toDateString() }}" value="{{ old('held_on', today()->toDateString()) }}">
                            @error('held_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Time</span>
                            <input type="time" name="held_at_time" required value="{{ old('held_at_time', '10:00') }}">
                            @error('held_at_time') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Whole site</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Minutes</span>
                            <input type="number" name="minutes" min="0" max="120" required value="{{ old('minutes', 0) }}">
                        </label>
                        <label class="field">
                            <span>Seconds</span>
                            <input type="number" name="seconds" min="0" max="59" required value="{{ old('seconds', 0) }}">
                        </label>
                    </div>
                    @error('minutes') <p class="field-error">{{ $message }}</p> @enderror
                    <label class="field">
                        <span>People out <small>(optional)</small></span>
                        <input type="number" name="people_count" min="1" value="{{ old('people_count') }}">
                    </label>
                    <label class="field">
                        <span>What to improve <small>(optional)</small></span>
                        <textarea name="notes" rows="3" maxlength="2000">{{ old('notes') }}</textarea>
                    </label>
                    <button type="submit" class="btn btn-primary">Record drill</button>
                </form>

                <form method="POST" action="{{ route('fire-safety.call-points.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a call point</h3>
                    <label class="field">
                        <span>Number</span>
                        <input type="text" name="code" maxlength="20" required value="{{ $errors->extinguisher->any() ? '' : old('code') }}" placeholder="e.g. CP-07" @error('code') aria-invalid="true" @enderror>
                        @error('code') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Where</span>
                        <input type="text" name="location" maxlength="160" required value="{{ $errors->extinguisher->any() ? '' : old('location') }}" placeholder="e.g. Loading bay 2, by the roller door">
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}">{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Add call point</button>
                </form>

                <form method="POST" action="{{ route('fire-safety.extinguishers.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add an extinguisher</h3>
                    <label class="field">
                        <span>Number</span>
                        <input type="text" name="code" maxlength="20" required value="{{ $errors->extinguisher->any() ? old('code') : '' }}" placeholder="e.g. FE-12" @error('code', 'extinguisher') aria-invalid="true" @enderror>
                        @error('code', 'extinguisher') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Type</span>
                        <select name="type" required>
                            @foreach (\App\Models\FireExtinguisher::TYPES as $value => $name)
                                <option value="{{ $value }}" @selected(old('type') === $value)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Where</span>
                        <input type="text" name="location" maxlength="160" required value="{{ $errors->extinguisher->any() ? old('location') : '' }}" placeholder="e.g. Kitchen, by the back door">
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}">{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Last serviced</span>
                        <input type="date" name="last_serviced_on" value="{{ old('last_serviced_on') }}" max="{{ today()->toDateString() }}" @error('last_serviced_on', 'extinguisher') aria-invalid="true" @enderror>
                        @error('last_serviced_on', 'extinguisher') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn">Add extinguisher</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
