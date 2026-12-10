@extends('layouts.app')

@section('title', $light->reference)

@section('content')
    <a href="{{ route('emergency-lighting.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Emergency lighting</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $light->reference }}</h2>
            <p class="page-sub">{{ $light->place() }} · {{ \App\Models\EmergencyLight::KINDS[$light->kind] ?? $light->kind }} · @include('emergency-lighting._status')</p>
            @if ($light->status() === 'failed')
                @php $failure = $light->standingFailure(); @endphp
                <p class="field-error"><strong>{{ $failure->kind === 'annual' ? 'This light failed its annual 3-hour test' : 'This light failed its last test' }}: {{ $failure->notes }}. Get it repaired, then {{ $failure->kind === 'annual' ? 'do the 3-hour test again' : 'test it again' }}.</strong></p>
            @endif
            @if ($light->retired_on === null)
                <p class="muted small">Next monthly test {{ $light->monthlyDueOn()?->format('j M Y') ?? 'now' }} · next annual test {{ $light->annualDueOn()->format('j M Y') }}</p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Tests</h3>
            @if ($light->tests->isEmpty())
                <p class="muted">No tests recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Test</th><th>Result</th><th>Notes</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($light->tests as $test)
                                <tr>
                                    <td class="nowrap">{{ $test->tested_on->format('j M Y') }}</td>
                                    <td>{{ \App\Models\EmergencyLightTest::KINDS[$test->kind] ?? $test->kind }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $test->result === 'pass', 'pill-fail' => $test->result === 'fail'])>{{ \App\Models\EmergencyLightTest::RESULTS[$test->result] ?? $test->result }}</span></td>
                                    <td>{{ $test->notes }}</td>
                                    <td>{{ $test->user?->name }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('fire_safety.edit')
            <aside class="ticket-sidebar">
                @if ($light->retired_on === null)
                    <form method="POST" action="{{ route('emergency-lighting.tests.store', $light) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a test</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="tested_on" required max="{{ today()->toDateString() }}" value="{{ old('tested_on', today()->toDateString()) }}" @error('tested_on', 'test') aria-invalid="true" @enderror>
                                @error('tested_on', 'test') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Test</span>
                                <select name="kind">
                                    @foreach (\App\Models\EmergencyLightTest::KINDS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('kind', 'monthly') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <label class="field">
                            <span>Result</span>
                            <select name="result">
                                @foreach (\App\Models\EmergencyLightTest::RESULTS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('result', 'pass') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Notes <small class="muted">(say what was wrong if it failed)</small></span>
                            <input type="text" name="notes" maxlength="300" value="{{ old('notes') }}" @error('notes', 'test') aria-invalid="true" @enderror>
                            @error('notes', 'test') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save test</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('emergency-lighting.update', $light) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('emergency-lighting._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('emergency-lighting.retire', $light) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $light->retired_on ? 'Bring back into use' : 'Retire this light' }}</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
