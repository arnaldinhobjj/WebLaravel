@extends('layouts.app')

@section('title', $defibrillator->reference)

@section('content')
    <a href="{{ route('defibrillators.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Defibrillators</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $defibrillator->reference }}</h2>
            <p class="page-sub">{{ collect([$defibrillator->place(), $defibrillator->model, $defibrillator->outside ? 'outside, public access' : null])->filter()->implode(' · ') }} · @include('defibrillators._status')</p>
            <p class="muted small">
                Pads expire {{ $defibrillator->pads_expire_on?->format('j M Y') ?? 'date not recorded' }} ·
                battery expires {{ $defibrillator->battery_expires_on?->format('j M Y') ?? 'date not recorded' }}
            </p>
            @if (in_array($defibrillator->status(), ['failed', 'expired'], true))
                <p class="field-error"><strong>This defibrillator may not work. Put a sign on it pointing to the nearest working one until it is fixed.</strong></p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Checks</h3>
            @if ($defibrillator->checks->isEmpty())
                <p class="muted">No checks recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>What was wrong</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($defibrillator->checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $check->passed, 'pill-fail' => ! $check->passed])>{{ $check->passed ? 'Ready' : 'Failed' }}</span></td>
                                    <td>
                                        @foreach ($check->faultLabels() as $fault)
                                            <div>{{ $fault }}</div>
                                        @endforeach
                                        @if ($check->notes) <span class="muted small">{{ $check->notes }}</span> @endif
                                    </td>
                                    <td>{{ $check->user?->name }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('defibrillators.edit')
            <aside class="ticket-sidebar">
                @if ($defibrillator->retired_on === null)
                    <form method="POST" action="{{ route('defibrillators.checks.store', $defibrillator) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a check</h3>
                        <label class="field">
                            <span>Date</span>
                            <input type="date" name="checked_on" required max="{{ today()->toDateString() }}" value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                            @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <fieldset class="field check-list">
                            <legend>Untick anything that isn’t right</legend>
                            @foreach (\App\Models\Defibrillator::CHECKS as $key => $label)
                                <label class="check"><input type="checkbox" name="ok[]" value="{{ $key }}" @checked(in_array($key, $errors->hasBag('check') ? old('ok', []) : array_keys(\App\Models\Defibrillator::CHECKS), true))> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <label class="field">
                            <span>Notes <small class="muted">(say what is wrong if anything failed)</small></span>
                            <textarea name="notes" rows="2" maxlength="300" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                            @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Fitted new pads? <small class="muted">Their expiry</small></span>
                                <input type="date" name="pads_expire_on" value="{{ old('pads_expire_on') }}" @error('pads_expire_on', 'check') aria-invalid="true" @enderror>
                                @error('pads_expire_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>New battery? <small class="muted">Its expiry</small></span>
                                <input type="date" name="battery_expires_on" value="{{ old('battery_expires_on') }}" @error('battery_expires_on', 'check') aria-invalid="true" @enderror>
                                @error('battery_expires_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary">Save check</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('defibrillators.update', $defibrillator) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('defibrillators._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('defibrillators.retire', $defibrillator) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $defibrillator->retired_on ? 'Bring back into use' : 'Retire this defibrillator' }}</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
