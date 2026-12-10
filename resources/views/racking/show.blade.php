@extends('layouts.app')

@section('title', 'Racking '.$run->reference)

@section('content')
    <a href="{{ route('racking.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Racking</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Run {{ $run->reference }}</h2>
            <p class="page-sub">{{ collect([$run->warehouse?->name, $run->description])->filter()->implode(' · ') }} · @include('racking._status')</p>
            @if ($run->status() === 'red')
                <p class="field-error"><strong>Do not use. Offload the damaged bays and keep them out of use until the repair is signed off.</strong></p>
            @endif
            @if ($run->retired_on === null && $run->lastInspection)
                <p class="muted">Next in-house inspection by {{ $run->internalDueOn()->format('j M Y') }} · next expert inspection {{ $run->expertDueOn() ? 'by '.$run->expertDueOn()->format('j M Y') : 'needed now' }}</p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Damage</h3>
            @if ($run->damages->isEmpty())
                <p class="muted">No damage reported.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Found</th><th>Where</th><th>Grade</th><th>What</th><th>Repaired</th></tr></thead>
                        <tbody>
                            @foreach ($run->damages as $damage)
                                <tr>
                                    <td class="nowrap">{{ $damage->found_on->format('j M Y') }} <div class="muted small">{{ $damage->reportedBy?->name }}</div></td>
                                    <td>{{ $damage->position }}</td>
                                    <td class="nowrap">
                                        @include('racking._severity', ['severity' => $damage->severity])
                                        @if ($damage->repaired_on === null && $damage->severity === 'amber')
                                            @if ($damage->isRed()) <span class="due-badge is-overdue">Repair overdue: now red</span> @else <span class="due-badge">Repair by {{ $damage->repairBy()->format('j M Y') }}</span> @endif
                                        @endif
                                    </td>
                                    <td>{{ $damage->description }}</td>
                                    <td>
                                        @if ($damage->repaired_on)
                                            {{ $damage->repaired_on->format('j M Y') }} <span class="muted small">{{ $damage->repairedBy?->name }}</span>
                                            @if ($damage->repair_note) <div class="muted small">{{ $damage->repair_note }}</div> @endif
                                        @elsecan('racking.edit')
                                            <form method="POST" action="{{ route('racking.damages.repair', [$run, $damage]) }}" class="inline-form">
                                                @csrf
                                                <input type="text" name="repair_note" maxlength="300" placeholder="What was done (optional)" aria-label="What was done">
                                                <button type="submit" class="btn btn-sm">Repaired</button>
                                            </form>
                                        @else
                                            <span class="muted">Open</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">Inspections</h3>
            @if ($run->inspections->isEmpty())
                <p class="muted">No inspections recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Kind</th><th>Inspector</th><th>Notes</th></tr></thead>
                        <tbody>
                            @foreach ($run->inspections as $inspection)
                                <tr>
                                    <td class="nowrap">{{ $inspection->inspected_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ \App\Models\RackingRun::INSPECTION_KINDS[$inspection->kind] ?? $inspection->kind }}</td>
                                    <td>{{ $inspection->inspector }}</td>
                                    <td>{{ $inspection->notes }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <aside class="ticket-sidebar">
            @if ($run->retired_on === null)
                @can('racking.report')
                    <form method="POST" action="{{ route('racking.damages.store', $run) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Report damage</h3>
                        <label class="field">
                            <span>Where</span>
                            <input type="text" name="position" maxlength="60" required value="{{ old('position') }}" placeholder="e.g. Bay 3, front upright, level 1" @error('position', 'damage') aria-invalid="true" @enderror>
                            @error('position', 'damage') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <fieldset class="field">
                            <legend>How bad</legend>
                            @foreach (\App\Models\RackingDamage::SEVERITIES as $value => $severity)
                                <label class="check"><input type="radio" name="severity" value="{{ $value }}" @checked(old('severity', 'amber') === $value)> <strong>{{ $severity['label'] }}</strong>: {{ $severity['action'] }}</label>
                            @endforeach
                        </fieldset>
                        <label class="field">
                            <span>What is damaged</span>
                            <textarea name="description" rows="2" maxlength="300" required @error('description', 'damage') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                            @error('description', 'damage') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Report</button>
                    </form>
                @endcan
                @can('racking.edit')
                    <form method="POST" action="{{ route('racking.inspections.store', $run) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record an inspection</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="inspected_on" required max="{{ today()->toDateString() }}" value="{{ old('inspected_on', today()->toDateString()) }}" @error('inspected_on', 'inspection') aria-invalid="true" @enderror>
                                @error('inspected_on', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Kind</span>
                                <select name="kind">
                                    @foreach (\App\Models\RackingRun::INSPECTION_KINDS as $value => $label)
                                        <option value="{{ $value }}" @selected(old('kind', 'internal') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <label class="field">
                            <span>Inspector</span>
                            <input type="text" name="inspector" maxlength="120" required value="{{ old('inspector') }}" @error('inspector', 'inspection') aria-invalid="true" @enderror>
                            @error('inspector', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Notes <small class="muted">(optional)</small></span>
                            <textarea name="notes" rows="2" maxlength="500">{{ old('notes') }}</textarea>
                        </label>
                        <button type="submit" class="btn">Save inspection</button>
                    </form>
                @endcan
            @endif
            @can('racking.edit')
                <form method="POST" action="{{ route('racking.update', $run) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('racking._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('racking.retire', $run) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $run->retired_on ? 'Bring back into use' : 'Retire this run' }}</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
