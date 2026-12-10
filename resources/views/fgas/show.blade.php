@extends('layouts.app')

@section('title', $unit->reference)

@section('content')
    <a href="{{ route('fgas.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> F-gas</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $unit->reference }} {{ $unit->name }}</h2>
            <p class="page-sub">{{ number_format($unit->charge_kg, 2) }} kg of {{ $unit->refrigerant }} (GWP {{ number_format($unit->gwp) }}) = {{ number_format($unit->tonnesCo2e(), 2) }} tonnes CO2e{{ $unit->place() ? ' · '.$unit->place() : '' }} · @include('fgas._status')</p>
        </div>
    </div>

    @if ($unit->retired_on === null && $unit->status() === 'leak')
        <div class="notice notice-warning"><p><strong>Leak found on {{ $unit->lastCheck->checked_on->format('j M Y') }}{{ $unit->lastCheck->notes ? ': '.$unit->lastCheck->notes : '' }}.</strong> {{ $unit->lastCheck->repaired ? 'Repaired; a' : 'Repair it as soon as possible. A' }} follow-up check is needed by {{ $unit->nextDueOn()->format('j M Y') }} to show the repair worked.</p></div>
    @endif
    @if ($unit->retired_on === null && $unit->needsLeakDetection())
        <div class="notice notice-warning"><p>It holds 500 tonnes CO2e or more, so it must have automatic leak detection fitted and checked every year.</p></div>
    @endif
    @if ($unit->retired_on === null && $unit->isTopUpBanned())
        <div class="notice notice-warning"><p>Its refrigerant has a GWP of 2,500 or more and it holds 40 tonnes CO2e or more, so it can only be topped up with recycled or reclaimed refrigerant. Plan to replace or convert it.</p></div>
    @endif

    <div @class(['ticket-layout' => auth()->user()->can('fgas.edit')])>
        <div>
            <dl class="facts card">
                <dt>Leak checks</dt><dd>{{ $unit->checkEveryMonths() === null ? 'Not needed under 5 tonnes CO2e' : 'Every '.$unit->checkEveryMonths().' months'.($unit->has_leak_detection ? ', with automatic leak detection' : '') }}</dd>
                <dt>Last checked</dt><dd>{{ $unit->lastCheck?->checked_on->format('j M Y') ?? 'Never' }}</dd>
                @if ($unit->nextDueOn())
                    <dt>Next check by</dt><dd>{{ $unit->nextDueOn()->format('j M Y') }}</dd>
                @endif
            </dl>

            <h3 class="sub-title">Leak checks</h3>
            @if ($unit->checks->isEmpty())
                <p class="muted">None recorded.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>Topped up</th><th>Engineer</th><th>Notes</th></tr></thead>
                        <tbody>
                            @foreach ($unit->checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }}</td>
                                    <td class="nowrap">@if ($check->leak_found) <span class="pill pill-fail">Leak{{ $check->repaired ? ', repaired' : '' }}</span> @else <span class="pill pill-pass">No leak</span> @endif</td>
                                    <td class="nowrap">{{ $check->refilled_kg !== null ? number_format($check->refilled_kg, 2).' kg' : '' }}@if ($check->refilled_kg !== null && $check->refrigerant && $check->refrigerant !== $unit->refrigerant) of {{ $check->refrigerant }}@endif</td>
                                    <td>{{ $check->engineer }}</td>
                                    <td>{{ $check->notes }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted small">Keep these records for at least 5 years.</p>
            @endif
        </div>
        @can('fgas.edit')
            <aside class="ticket-sidebar">
                @if ($unit->retired_on === null)
                    <form method="POST" action="{{ route('fgas.checks.store', $unit) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a leak check</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="checked_on" required max="{{ today()->toDateString() }}" value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                                @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Result</span>
                                <select name="result">
                                    <option value="none" @selected(old('result', 'none') === 'none')>No leak</option>
                                    <option value="leak" @selected(old('result') === 'leak')>Leak found</option>
                                </select>
                            </label>
                        </div>
                        <label class="field">
                            <span>Engineer <small class="muted">(F-gas certified)</small></span>
                            <input type="text" name="engineer" maxlength="120" required value="{{ old('engineer') }}" @error('engineer', 'check') aria-invalid="true" @enderror>
                            @error('engineer', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="check"><input type="checkbox" name="repaired" value="1" @checked(old('repaired'))> Leak repaired</label>
                        @error('repaired', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        <label class="field">
                            <span>Refrigerant added, kg <small class="muted">(if any)</small></span>
                            <input type="number" name="refilled_kg" step="0.01" min="0.01" max="999999" value="{{ old('refilled_kg') }}" @error('refilled_kg', 'check') aria-invalid="true" @enderror>
                            @error('refilled_kg', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Notes <small class="muted">(needed for a leak)</small></span>
                            <textarea name="notes" rows="2" maxlength="500" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                            @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save check</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('fgas.update', $unit) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('fgas._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('fgas.retire', $unit) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $unit->retired_on ? 'Bring back into use' : 'Retire this unit' }}</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
