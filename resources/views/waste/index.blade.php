@extends('layouts.app')

@section('title', 'Waste')

@php
    $kg = fn (float $value): string => $value > 0 ? number_format($value, $value < 100 ? 1 : 0) : '—';
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Waste and recycling</h2>
            <p class="page-sub">Every collection from site by stream and weight, with monthly totals and the share recycled.</p>
        </div>
        <div class="page-head-actions">
            @if ($year - 1 >= now()->year - 10)<a href="{{ route('waste.index', ['year' => $year - 1]) }}" class="btn btn-sm" aria-label="Previous year"><x-icon name="arrow-left" :size="14" /></a>@endif
            <strong class="year-label">{{ $year }}</strong>
            @if ($year < now()->year)
                <a href="{{ route('waste.index', ['year' => $year + 1]) }}" class="btn btn-sm" aria-label="Next year"><x-icon name="chevron-right" :size="14" /></a>
            @endif
            <a href="{{ route('waste.export', ['year' => $year]) }}" class="btn"><x-icon name="download" :size="16" /> CSV</a>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">Collected in {{ $year }}</span>
            <strong>{{ number_format($yearTotals['total'] / 1000, 2) }} tonnes</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $yearTotals['rate'] !== null && $yearTotals['rate'] < 50])>
            <span class="muted">Recycled</span>
            <strong>{{ $yearTotals['rate'] === null ? '—' : $yearTotals['rate'].'%' }}</strong>
            @if ($lastYearRate !== null && $yearTotals['rate'] !== null)
                <small class="muted">{{ $lastYearRate }}% in {{ $year - 1 }}</small>
            @endif
        </div>
    </div>

    <h3 class="sub-title">By month, in kg</h3>
            @if ($yearTotals['total'] == 0)
                <p class="muted">Nothing logged for {{ $year }}.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table waste-table">
                        <thead>
                            <tr>
                                <th>Month</th>
                                @foreach ($usedStreams as $label) <th class="num">{{ $label }}</th> @endforeach
                                <th class="num">Total</th>
                                <th>Recycled</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($months as $month => $totals)
                                @continue($totals['total'] == 0 && \Carbon\Carbon::create($year, $month)->isFuture())
                                <tr>
                                    <td>{{ \Carbon\Carbon::create($year, $month)->format('M') }}</td>
                                    @foreach ($usedStreams as $stream => $label) <td class="num">{{ $kg($totals['streams'][$stream]) }}</td> @endforeach
                                    <td class="num"><strong>{{ $kg($totals['total']) }}</strong></td>
                                    <td class="nowrap">
                                        @if ($totals['rate'] !== null)
                                            <span class="rate-bar" aria-hidden="true"><span style="width: {{ $totals['rate'] }}%"></span></span> {{ $totals['rate'] }}%
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>{{ $year }}</th>
                                @foreach ($usedStreams as $stream => $label) <th class="num">{{ $kg($yearTotals['streams'][$stream]) }}</th> @endforeach
                                <th class="num">{{ $kg($yearTotals['total']) }}</th>
                                <th>{{ $yearTotals['rate'] }}%</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Collections</h3>
            @if ($recent->isEmpty())
                <p class="muted">None yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Stream</th><th class="num">kg</th><th>Contractor</th><th>Transfer note</th>@can('waste.delete')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($recent as $collection)
                                <tr>
                                    <td class="nowrap">{{ $collection->collected_on->format('j M') }}</td>
                                    <td>{{ $collection->streamLabel() }}@if ($collection->building) <span class="muted">· {{ $collection->building->name }}</span>@endif</td>
                                    <td class="num">{{ number_format($collection->weight_kg, 1) }}</td>
                                    <td>{{ $collection->contractor ?? '—' }}</td>
                                    <td>{{ $collection->transfer_note ?? '—' }}</td>
                                    @can('waste.delete')
                                        <td>
                                            <form method="POST" action="{{ route('waste.destroy', $collection) }}" data-confirm="Remove this collection?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted small">The latest 25; the CSV has every collection in {{ $year }}.</p>
            @endif
        </div>

        @can('waste.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('waste.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Log a collection</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Date</span>
                            <input type="date" name="collected_on" required max="{{ today()->toDateString() }}" value="{{ old('collected_on', today()->toDateString()) }}">
                            @error('collected_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Weight (kg)</span>
                            <input type="number" name="weight_kg" step="0.1" min="0.1" required value="{{ old('weight_kg') }}" @error('weight_kg') aria-invalid="true" @enderror>
                            @error('weight_kg') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Stream</span>
                        <select name="stream" required>
                            @foreach (\App\Models\WasteCollection::STREAMS as $value => $label)
                                <option value="{{ $value }}" @selected(old('stream') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Contractor <small>(optional)</small></span>
                        <input type="text" name="contractor" maxlength="80" list="waste-contractors" value="{{ old('contractor') }}">
                        <datalist id="waste-contractors">
                            @foreach ($contractors as $contractor) <option value="{{ $contractor }}"> @endforeach
                        </datalist>
                    </label>
                    <label class="field">
                        <span>Transfer note number <small>(optional)</small></span>
                        <input type="text" name="transfer_note" maxlength="40" value="{{ old('transfer_note') }}">
                    </label>
                    <label class="field">
                        <span>Building <small>(optional)</small></span>
                        <select name="building_id">
                            <option value="">Whole site</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Note <small>(optional)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Log collection</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
