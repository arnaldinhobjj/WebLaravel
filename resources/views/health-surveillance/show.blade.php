@extends('layouts.app')

@section('title', 'Health surveillance: '.$person->name)

@section('content')
    <a href="{{ route('health-surveillance.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Health surveillance</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Health surveillance: {{ $person->name }}</h2>
            <p class="page-sub">Confidential: only HR can see this page.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Checks they need</h3>
            @if ($enrolments->isEmpty())
                <p class="muted">Not enrolled for any checks.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Check</th><th>Why</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($enrolments as $enrolment)
                                <tr>
                                    <td>{{ \App\Models\HealthSurveillanceCheck::kindLabel($enrolment->kind) }}</td>
                                    <td>{{ $enrolment->reason }}</td>
                                    <td class="nowrap">@include('health-surveillance._status')</td>
                                    <td>
                                        @can('health_surveillance.edit')
                                            <form method="POST" action="{{ route('health-surveillance.enrolments.destroy', $enrolment) }}" class="inline-form" data-confirm="Stop {{ mb_strtolower(\App\Models\HealthSurveillanceCheck::kindLabel($enrolment->kind)) }} checks for {{ $person->name }}? Past checks are kept.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn">No longer needed</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">History</h3>
            @if ($checks->isEmpty())
                <p class="muted">No checks recorded.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Checked</th><th>Check</th><th>Outcome</th><th>Notes</th><th>Next due</th></tr></thead>
                        <tbody>
                            @foreach ($checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }} @if ($check->provider) <div class="muted small">{{ $check->provider }}</div> @endif</td>
                                    <td>{{ \App\Models\HealthSurveillanceCheck::kindLabel($check->kind) }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $check->outcome === 'fit', 'pill-fail' => $check->outcome === 'refer'])>{{ \App\Models\HealthSurveillanceCheck::OUTCOMES[$check->outcome] ?? $check->outcome }}</span></td>
                                    <td>{!! nl2br(e($check->notes)) !!}</td>
                                    <td class="nowrap">{{ $check->next_due_on->format('j M Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('health_surveillance.edit')
            @if ($enrolments->isNotEmpty())
                <aside class="ticket-sidebar">
                    <form method="POST" action="{{ route('health-surveillance.checks.store', $person) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a check</h3>
                        <label class="field">
                            <span>Check</span>
                            <select name="kind" @error('kind', 'check') aria-invalid="true" @enderror>
                                @foreach ($enrolments as $enrolment)
                                    <option value="{{ $enrolment->kind }}" @selected(old('kind') === $enrolment->kind)>{{ \App\Models\HealthSurveillanceCheck::kindLabel($enrolment->kind) }}</option>
                                @endforeach
                            </select>
                            @error('kind', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Checked on</span>
                            <input type="date" name="checked_on" required max="{{ today()->toDateString() }}" value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                            @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Outcome</span>
                            <select name="outcome">
                                @foreach (\App\Models\HealthSurveillanceCheck::OUTCOMES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('outcome', 'fit') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Notes <small class="muted">(restrictions or why they were referred; no medical detail)</small></span>
                            <textarea name="notes" rows="3" maxlength="2000" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                            @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Done by <small class="muted">(optional)</small></span>
                            <input type="text" name="provider" maxlength="120" value="{{ old('provider') }}">
                        </label>
                        <label class="field">
                            <span>Next due <small class="muted">(blank for the usual interval)</small></span>
                            <input type="date" name="next_due_on" value="{{ old('next_due_on') }}" @error('next_due_on', 'check') aria-invalid="true" @enderror>
                            @error('next_due_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save check</button>
                    </form>
                </aside>
            @endif
        @endcan
    </div>
@endsection
