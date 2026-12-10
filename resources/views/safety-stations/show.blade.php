@extends('layouts.app')

@section('title', $station->reference)

@section('content')
    <a href="{{ route('safety-stations.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Eyewash and spill kits</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $station->reference }}</h2>
            <p class="page-sub">{{ collect([\App\Models\SafetyStation::KINDS[$station->kind] ?? $station->kind, $station->place()])->filter()->implode(' · ') }} · {{ mb_strtolower($station->cadence()) }} · @include('safety-stations._status')</p>
            @if ($station->expires_on)
                <p class="muted small">Contents expire {{ $station->expires_on->format('j M Y') }}</p>
            @endif
            @if (in_array($station->status(), ['failed', 'expired'], true))
                <p class="field-error"><strong>This may not do its job. Put it right today, and point people to the nearest other one until it is.</strong></p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Checks</h3>
            @if ($station->checks->isEmpty())
                <p class="muted">No checks recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>What was wrong</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($station->checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $check->passed, 'pill-fail' => ! $check->passed])>{{ $check->passed ? 'OK' : 'Failed' }}</span></td>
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

        @canany(['safety_stations.check', 'safety_stations.edit'])
            <aside class="ticket-sidebar">
                @if ($station->retired_on === null)
                    @can('safety_stations.check')
                        <form method="POST" action="{{ route('safety-stations.checks.store', $station) }}" class="card">
                            @csrf
                            <h3 class="sub-title">Record a check</h3>
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="checked_on" required max="{{ today()->toDateString() }}" value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                                @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <fieldset class="field check-list">
                                <legend>Untick anything that isn’t right</legend>
                                @foreach ($station->checkList() as $key => $label)
                                    <label class="check"><input type="checkbox" name="ok[]" value="{{ $key }}" @checked(in_array($key, $errors->hasBag('check') ? old('ok', []) : array_keys($station->checkList()), true))> {{ $label }}</label>
                                @endforeach
                            </fieldset>
                            <label class="field">
                                <span>Notes <small class="muted">(say what is wrong if anything failed)</small></span>
                                <textarea name="notes" rows="2" maxlength="300" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                                @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            @unless ($station->isFlushed())
                                <label class="field">
                                    <span>Restocked or new bottles? <small class="muted">New expiry date</small></span>
                                    <input type="date" name="expires_on" value="{{ old('expires_on') }}" @error('expires_on', 'check') aria-invalid="true" @enderror>
                                    @error('expires_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                                </label>
                            @endunless
                            <button type="submit" class="btn btn-primary">Save check</button>
                        </form>
                    @endcan
                @endif
                @can('safety_stations.edit')
                    <form method="POST" action="{{ route('safety-stations.update', $station) }}" class="card">
                        @csrf
                        @method('PUT')
                        <h3 class="sub-title">Details</h3>
                        @include('safety-stations._fields')
                        <button type="submit" class="btn">Save</button>
                    </form>
                    <form method="POST" action="{{ route('safety-stations.retire', $station) }}" class="card">
                        @csrf
                        <button type="submit" class="link-btn">{{ $station->retired_on ? 'Bring back into use' : 'Retire this' }}</button>
                    </form>
                @endcan
            </aside>
        @endcanany
    </div>
@endsection
