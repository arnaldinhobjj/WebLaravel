@extends('layouts.app')

@section('title', 'Forklifts')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Forklifts</h2>
            <p class="page-sub">Before driving a truck each day, its operator checks it here. Anything wrong takes it off the road until a check passes. Only people with an in-date licence for that kind of truck can check one out.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['failed'] ?? 0) > 0])><span class="muted">Off road</span><strong>{{ $counts['failed'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Not checked today</span><strong>{{ $counts['unchecked'] ?? 0 }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => $licencesDue > 0])><span class="muted">Licences expired or due</span><strong>{{ $licencesDue }}</strong></div>
        </div>
    @endif

    <nav class="tabs" aria-label="Forklifts">
        @foreach (\App\Http\Controllers\ForkliftController::TABS as $key => $label)
            <a href="{{ route('forklifts.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            @if ($tab === 'operators')
                @if ($operators->isEmpty())
                    <div class="empty-state"><p><strong>No licensed operators recorded.</strong></p></div>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Operator</th><th>Trucks</th><th>Trained</th><th>Licence</th>@can('forklifts.edit')<th></th>@endcan</tr></thead>
                            <tbody>
                                @foreach ($operators as $operator)
                                    <tr>
                                        <td>{{ $operator->user->name }} @if ($operator->certificate) <div class="muted small">{{ $operator->certificate }}</div> @endif</td>
                                        <td>{{ $operator->kindLabels() }}</td>
                                        <td class="nowrap">{{ $operator->trained_on->format('j M Y') }}</td>
                                        <td class="nowrap">@include('forklifts._licence')</td>
                                        @can('forklifts.edit')
                                            <td>
                                                <form method="POST" action="{{ route('forklifts.operators.destroy', $operator) }}" class="inline-form" data-confirm="Remove {{ $operator->user->name }}’s licence? They won’t be able to check out a truck.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="link-btn">Remove</button>
                                                </form>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @elseif ($trucks->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'retired' ? 'No retired trucks.' : 'No trucks recorded yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Truck</th><th>Warehouse</th><th>Last check</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($trucks as $forklift)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('forklifts.show', $forklift) }}">{{ $forklift->reference }}</a> <div class="muted small">{{ collect([\App\Models\Forklift::KINDS[$forklift->kind] ?? $forklift->kind, $forklift->make_model])->filter()->implode(' · ') }}</div></td>
                                    <td>{{ $forklift->warehouse?->name }}</td>
                                    <td class="nowrap">@if ($forklift->lastCheck) {{ $forklift->lastCheck->checked_on->format('j M Y') }} <div class="muted small">{{ $forklift->lastCheck->user?->name }}</div> @else <span class="muted">Never</span> @endif</td>
                                    <td class="nowrap">@include('forklifts._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('forklifts.edit')
            <aside class="ticket-sidebar">
                @if ($tab === 'operators')
                    <form method="POST" action="{{ route('forklifts.operators.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record training</h3>
                        <p class="muted small">For someone who already holds a licence, this renews it.</p>
                        <label class="field">
                            <span>Person</span>
                            <select name="user_id" required @error('user_id', 'operator') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            @error('user_id', 'operator') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <fieldset class="field">
                            <legend>Trained to drive</legend>
                            @foreach (\App\Models\Forklift::KINDS as $value => $label)
                                <label class="check"><input type="checkbox" name="kinds[]" value="{{ $value }}" @checked(in_array($value, (array) old('kinds', []), true))> {{ $label }}</label>
                            @endforeach
                            @error('kinds', 'operator') <p class="field-error">{{ $message }}</p> @enderror
                        </fieldset>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Trained on</span>
                                <input type="date" name="trained_on" required max="{{ today()->toDateString() }}" value="{{ old('trained_on', today()->toDateString()) }}" @error('trained_on', 'operator') aria-invalid="true" @enderror>
                                @error('trained_on', 'operator') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Runs out <small class="muted">(default 3 years)</small></span>
                                <input type="date" name="expires_on" value="{{ old('expires_on') }}" @error('expires_on', 'operator') aria-invalid="true" @enderror>
                                @error('expires_on', 'operator') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        </div>
                        <label class="field">
                            <span>Certificate number <small class="muted">(optional)</small></span>
                            <input type="text" name="certificate" maxlength="60" value="{{ old('certificate') }}">
                        </label>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('forklifts.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Add a truck</h3>
                        @include('forklifts._fields', ['forklift' => null])
                        <button type="submit" class="btn btn-primary">Add</button>
                    </form>
                @endif
            </aside>
        @endcan
    </div>
@endsection
