@extends('layouts.app')

@section('title', 'Driver checks: '.$person->name)

@section('content')
    <a href="{{ route('driving-licences.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Driver checks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Driver checks: {{ $person->name }}</h2>
            <p class="page-sub">@include('driving-licences._status')</p>
            @if (in_array(\App\Http\Controllers\DrivingLicenceController::statusOf($person), ['invalid', 'expired'], true))
                <p class="field-error"><strong>{{ $person->name }} must not drive for work until a check shows a valid licence.</strong></p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Checks</h3>
            @if ($checks->isEmpty())
                <p class="muted">No check on file.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Checked</th><th>Result</th><th>May drive</th><th>Points</th><th>Photocard until</th><th>Notes</th></tr></thead>
                        <tbody>
                            @foreach ($checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }} <div class="muted small">{{ $check->checkedBy?->name }}</div></td>
                                    <td class="nowrap">@if ($check->valid) <span class="pill pill-pass">Valid</span> @else <span class="pill pill-fail">Not valid</span> @endif</td>
                                    <td>{{ $check->categories }}</td>
                                    <td class="nowrap">{{ $check->points }}</td>
                                    <td class="nowrap">{{ $check->licence_expires_on?->format('j M Y') }}</td>
                                    <td>{{ $check->notes }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('driving_licences.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('driving-licences.store', $person) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record a check</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Checked on</span>
                            <input type="date" name="checked_on" required max="{{ today()->toDateString() }}" value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                            @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Result</span>
                            <select name="result">
                                <option value="valid" @selected(old('result', 'valid') === 'valid')>Valid licence</option>
                                <option value="invalid" @selected(old('result') === 'invalid')>Not valid to drive</option>
                            </select>
                        </label>
                    </div>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>May drive</span>
                            <input type="text" name="categories" maxlength="60" required value="{{ old('categories', $person->lastDrivingLicenceCheck?->categories) }}" placeholder="e.g. B, BE" @error('categories', 'check') aria-invalid="true" @enderror>
                            @error('categories', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Penalty points</span>
                            <input type="number" name="points" min="0" max="99" required value="{{ old('points', 0) }}" @error('points', 'check') aria-invalid="true" @enderror>
                            @error('points', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Photocard runs out <small class="muted">(optional)</small></span>
                        <input type="date" name="licence_expires_on" value="{{ old('licence_expires_on', $person->lastDrivingLicenceCheck?->licence_expires_on?->toDateString()) }}" @error('licence_expires_on', 'check') aria-invalid="true" @enderror>
                        @error('licence_expires_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Notes <small class="muted">(needed if not valid)</small></span>
                        <textarea name="notes" rows="2" maxlength="300" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                        @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Save check</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
