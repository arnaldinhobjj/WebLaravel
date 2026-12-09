@extends('layouts.app')

@section('title', $vehicle->registration)

@section('content')
    <a href="{{ route('fleet.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Fleet</a>

    <div class="page-head">
        <div>
            <h2 class="section-title"><span class="registration">{{ $vehicle->registration }}</span> {{ $vehicle->make_model }}</h2>
            <p class="page-sub">{{ $vehicle->kindLabel() }} · {{ $vehicle->statusLabel() }} · {{ $vehicle->driver ? 'Driven by '.$vehicle->driver->name : 'Pool vehicle' }}</p>
        </div>
        <div class="page-head-actions">
            @if ($vehicle->status === 'active')
                @can('fleet.check')
                    <a href="{{ route('fleet.checks.create', $vehicle) }}" class="btn btn-primary"><x-icon name="list-checks" :size="16" /> Walkaround check</a>
                @endcan
            @endif
            @can('fleet.edit')
                <a href="{{ route('fleet.edit', $vehicle) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Mileage</h3>
            @if ($readings->isEmpty())
                <p class="muted">No readings yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th class="num">Odometer</th><th class="num">Since the one before</th><th>Note</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($readings as $reading)
                                @php $previous = $readings->get($loop->index + 1); @endphp
                                <tr>
                                    <td class="nowrap">{{ $reading->read_on->format('j M Y') }}</td>
                                    <td class="num">{{ number_format($reading->odometer) }}</td>
                                    <td class="num">{{ $previous ? '+'.number_format($reading->odometer - $previous->odometer) : '—' }}</td>
                                    <td>{{ $reading->note ?? '' }}</td>
                                    <td>{{ $reading->user?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <h3 class="sub-title" id="checks">Walkaround checks</h3>
            @if ($checks->isEmpty())
                <p class="muted">No checks yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>By</th><th>Result</th></tr></thead>
                        <tbody>
                            @foreach ($checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_at->format('j M Y, H:i') }}</td>
                                    <td class="nowrap">{{ $check->user?->name ?? '—' }}</td>
                                    <td>
                                        @if ($check->defects === [])
                                            <span class="pill pill-pass">All OK</span>
                                        @else
                                            <span class="pill pill-fail">{{ $check->safe_to_drive ? 'Defect' : 'Not safe to drive' }}</span>
                                            {{ implode(', ', $check->defectLabels()) }}
                                            @if ($check->note) <br><span class="muted small">{{ $check->note }}</span> @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($vehicle->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($vehicle->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="profile-facts">
                    <dt>MOT</dt><dd>@include('fleet._due', ['date' => $vehicle->mot_due_on])</dd>
                    <dt>Service</dt><dd>@include('fleet._due', ['date' => $vehicle->service_due_on])</dd>
                    <dt>Odometer</dt><dd>{{ $readings->first() ? number_format($readings->first()->odometer) : '—' }}</dd>
                    <dt>This year</dt><dd>{{ $milesThisYear === null ? '—' : number_format($milesThisYear) }}</dd>
                </dl>
            </div>
            @can('fleet.edit')
                <form method="POST" action="{{ route('fleet.readings.store', $vehicle) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a reading</h3>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="read_on" required max="{{ today()->toDateString() }}" value="{{ old('read_on', today()->toDateString()) }}" @error('read_on') aria-invalid="true" @enderror>
                        @error('read_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Odometer</span>
                        <input type="number" name="odometer" min="0" required inputmode="numeric" value="{{ old('odometer') }}" @error('odometer') aria-invalid="true" @enderror>
                        @error('odometer') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small>(optional)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. Before service">
                    </label>
                    <button type="submit" class="btn btn-primary">Save reading</button>
                </form>
            @endcan
            @can('fleet.delete')
                <form method="POST" action="{{ route('fleet.destroy', $vehicle) }}" data-confirm="Remove {{ $vehicle->registration }} and its mileage? Mark it sold instead to keep the record.">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this vehicle</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
