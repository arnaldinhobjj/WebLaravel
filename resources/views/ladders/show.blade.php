@extends('layouts.app')

@section('title', $ladder->reference)

@section('content')
    <a href="{{ route('ladders.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Ladders</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $ladder->reference }}</h2>
            <p class="page-sub">{{ collect([\App\Models\Ladder::KINDS[$ladder->kind] ?? $ladder->kind, $ladder->place()])->filter()->implode(' · ') }} · {{ mb_strtolower(\App\Models\Ladder::INSPECT_MONTHS[$ladder->inspect_months] ?? '') }} · @include('ladders._status')</p>
            @if ($ladder->status() === 'failed')
                <p class="field-error"><strong>Do not use this ladder. It failed its last inspection and stays out of use until it is repaired, or retire it if it can’t be.</strong></p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Inspections</h3>
            @if ($ladder->inspections->isEmpty())
                <p class="muted">No inspections recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>Faults</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($ladder->inspections as $inspection)
                                <tr>
                                    <td class="nowrap">{{ $inspection->inspected_on->format('j M Y') }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $inspection->passed, 'pill-fail' => ! $inspection->passed])>{{ $inspection->passed ? 'Passed' : 'Failed' }}</span></td>
                                    <td>
                                        @foreach ($inspection->faultLabels() as $fault)
                                            <div>{{ $fault }}</div>
                                        @endforeach
                                        @if ($inspection->notes) <span class="muted small">{{ $inspection->notes }}</span> @endif
                                    </td>
                                    <td>{{ $inspection->user?->name }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('ladders.edit')
            <aside class="ticket-sidebar">
                @if ($ladder->retired_on === null)
                    <form method="POST" action="{{ route('ladders.inspections.store', $ladder) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record an inspection</h3>
                        <label class="field">
                            <span>Date</span>
                            <input type="date" name="inspected_on" required max="{{ today()->toDateString() }}" value="{{ old('inspected_on', today()->toDateString()) }}" @error('inspected_on', 'inspection') aria-invalid="true" @enderror>
                            @error('inspected_on', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <fieldset class="field check-list">
                            <legend>Untick anything that isn’t right</legend>
                            @foreach (\App\Models\Ladder::CHECKS as $key => $label)
                                <label class="check"><input type="checkbox" name="ok[]" value="{{ $key }}" @checked(in_array($key, $errors->hasBag('inspection') ? old('ok', []) : array_keys(\App\Models\Ladder::CHECKS), true))> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <label class="field">
                            <span>Notes <small class="muted">(say what is wrong if anything failed)</small></span>
                            <textarea name="notes" rows="2" maxlength="500" @error('notes', 'inspection') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                            @error('notes', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save inspection</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('ladders.update', $ladder) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('ladders._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('ladders.retire', $ladder) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $ladder->retired_on ? 'Bring back into use' : 'Retire this ladder' }}</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
