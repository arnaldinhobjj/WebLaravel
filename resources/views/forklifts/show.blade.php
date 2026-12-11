@extends('layouts.app')

@section('title', $forklift->reference)

@section('content')
    <a href="{{ route('forklifts.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Forklifts</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $forklift->reference }}</h2>
            <p class="page-sub">{{ collect([\App\Models\Forklift::KINDS[$forklift->kind] ?? $forklift->kind, $forklift->make_model, $forklift->warehouse?->name])->filter()->implode(' · ') }} · @include('forklifts._status')</p>
            @if ($forklift->status() === 'failed')
                <p class="field-error"><strong>Do not use. Its last check found: {{ implode('; ', $forklift->lastCheck->faultLabels()) }}.</strong> It stays off the road until a check passes.</p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Checks</h3>
            @if ($forklift->checks->isEmpty())
                <p class="muted">Not checked yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>By</th><th>Hours</th><th>Result</th></tr></thead>
                        <tbody>
                            @foreach ($forklift->checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }}</td>
                                    <td>{{ $check->user?->name }}</td>
                                    <td class="nowrap">{{ $check->hours }}</td>
                                    <td>
                                        @if ($check->passed) <span class="pill pill-pass">Passed</span> @else <span class="pill pill-fail">Failed</span> <div class="small">{{ implode('; ', $check->faultLabels()) }}</div> @endif
                                        @if ($check->notes) <div class="muted small">{{ $check->notes }}</div> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <aside class="ticket-sidebar">
            @if ($forklift->retired_on === null)
                @can('forklifts.check')
                    <form method="POST" action="{{ route('forklifts.checks.store', $forklift) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Pre-use check</h3>
                        @error('operator', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        @if ($licence === null || ! $licence->mayDrive($forklift->kind))
                            <p class="muted">You need an in-date licence for this kind of truck to check it out.</p>
                        @else
                            <fieldset class="field">
                                <legend>Tick each one that is fine</legend>
                                @php($ticked = $errors->hasBag('check') ? (array) old('ok', []) : array_keys(\App\Models\Forklift::CHECKS))
                                @foreach (\App\Models\Forklift::CHECKS as $value => $label)
                                    <label class="check"><input type="checkbox" name="ok[]" value="{{ $value }}" @checked(in_array($value, $ticked, true))> {{ $label }}</label>
                                @endforeach
                            </fieldset>
                            <label class="field">
                                <span>Hour meter <small class="muted">(optional)</small></span>
                                <input type="number" name="hours" min="0" inputmode="numeric" value="{{ old('hours') }}" @error('hours', 'check') aria-invalid="true" @enderror>
                                @error('hours', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Notes <small class="muted">(say what is wrong with anything not ticked)</small></span>
                                <textarea name="notes" rows="2" maxlength="500" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                                @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn btn-primary">Save check</button>
                        @endif
                    </form>
                @endcan
            @endif
            @can('forklifts.edit')
                <form method="POST" action="{{ route('forklifts.update', $forklift) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('forklifts._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('forklifts.retire', $forklift) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $forklift->retired_on ? 'Bring back into use' : 'Retire this truck' }}</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
