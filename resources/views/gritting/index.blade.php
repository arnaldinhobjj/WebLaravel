@extends('layouts.app')

@section('title', 'Gritting')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Gritting</h2>
            <p class="page-sub">When frost or snow is forecast, grit the paths and car parks before people arrive, and log each round here.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Last gritted</span><strong>{{ $lastRun ? $lastRun->done_at->diffForHumans() : 'Never' }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $stock < \App\Models\GrittingRun::LOW_SALT_KG])><span class="muted">Salt in stock</span><strong>{{ number_format($stock) }} kg</strong></div>
        <div class="card stat-card"><span class="muted">Since {{ $winterStart->format('j M') }}</span><strong>{{ $winterRuns }} {{ str('round')->plural($winterRuns) }} · {{ number_format($winterSalt) }} kg</strong></div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Rounds</h3>
            @if ($runs->isEmpty())
                <div class="empty-state"><p><strong>Nothing gritted yet this season.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>Areas</th><th class="num">Salt</th><th class="num">Air</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($runs as $run)
                                <tr>
                                    <td class="nowrap">{{ $run->done_at->format('D j M, H:i') }}</td>
                                    <td class="wide-cell">{{ implode(', ', $run->areas) }} @if ($run->note) <br><span class="muted small">{{ $run->note }}</span> @endif</td>
                                    <td class="num nowrap">{{ number_format($run->salt_kg) }} kg</td>
                                    <td class="num nowrap">{{ $run->air_temp_c !== null ? \App\Models\Fridge::celsius($run->air_temp_c) : '—' }}</td>
                                    <td class="nowrap">{{ $run->user?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $runs->links() }}
            @endif
        </div>

        <aside class="ticket-sidebar">
            @can('gritting.log')
                <form method="POST" action="{{ route('gritting.runs.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Log a round</h3>
                    @php $active = $areas->where('active', true); @endphp
                    @if ($active->isEmpty())
                        <p class="muted">Add the areas to grit first.</p>
                    @else
                        <fieldset class="check-list">
                            <legend>Areas gritted</legend>
                            @foreach ($active as $area)
                                <label class="check"><input type="checkbox" name="areas[]" value="{{ $area->id }}" @checked(in_array((string) $area->id, $errors->hasBag('run') ? array_map('strval', (array) old('areas', [])) : $active->pluck('id')->map(fn ($id) => (string) $id)->all(), true))> {{ $area->name }}</label>
                            @endforeach
                            @error('areas', 'run') <p class="field-error">{{ $message }}</p> @enderror
                        </fieldset>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Salt used (kg)</span>
                                <input type="number" name="salt_kg" min="0" max="5000" required value="{{ old('salt_kg') }}" @error('salt_kg', 'run') aria-invalid="true" @enderror>
                                @error('salt_kg', 'run') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Air °C <small class="muted">(optional)</small></span>
                                <input type="number" name="air_temp_c" step="0.5" min="-30" max="20" value="{{ old('air_temp_c') }}">
                            </label>
                        </div>
                        <label class="field">
                            <span>When <small class="muted">(blank for now)</small></span>
                            <input type="datetime-local" name="done_at" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('done_at') }}" @error('done_at', 'run') aria-invalid="true" @enderror>
                            @error('done_at', 'run') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small class="muted">(optional)</small></span>
                            <input type="text" name="note" maxlength="300" value="{{ old('note') }}" placeholder="e.g. Snow forecast from 6am">
                        </label>
                        <button type="submit" class="btn btn-primary">Log round</button>
                    @endif
                </form>
            @endcan

            <div class="card">
                <h3 class="sub-title">Areas</h3>
                @if ($areas->isEmpty())
                    <p class="muted">None yet.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($areas as $area)
                            <li @class(["gritting-area", "muted" => ! $area->active])>
                                {{ $area->name }}
                                @can('gritting.edit')
                                    <form method="POST" action="{{ route('gritting.areas.toggle', $area) }}" class="gritting-toggle">@csrf<button type="submit" class="link-btn small">{{ $area->active ? 'Remove' : 'Restore' }}</button></form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
                @can('gritting.edit')
                    <form method="POST" action="{{ route('gritting.areas.store') }}" class="action-done-form">
                        @csrf
                        <input type="text" name="name" maxlength="80" required placeholder="e.g. Staff car park" aria-label="New area">
                        <button type="submit" class="btn btn-sm">Add</button>
                    </form>
                    @error('name', 'area') <p class="field-error">{{ $message }}</p> @enderror
                @endcan
            </div>

            <div class="card">
                <h3 class="sub-title">Salt deliveries</h3>
                @if ($deliveries->isEmpty())
                    <p class="muted">None recorded.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($deliveries as $delivery)
                            <li>{{ $delivery->delivered_on->format('j M Y') }} · <strong>{{ number_format($delivery->kg) }} kg</strong>@if ($delivery->supplier) <span class="muted">· {{ $delivery->supplier }}</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
                @can('gritting.edit')
                    <form method="POST" action="{{ route('gritting.deliveries.store') }}">
                        @csrf
                        <div class="field-row field-row-2">
                            <label class="field"><span>Date</span><input type="date" name="delivered_on" required max="{{ today()->toDateString() }}" value="{{ old('delivered_on', today()->toDateString()) }}"></label>
                            <label class="field"><span>Kg</span><input type="number" name="kg" min="1" required value="{{ old('kg') }}"></label>
                        </div>
                        @error('kg', 'delivery') <p class="field-error">{{ $message }}</p> @enderror
                        <label class="field"><span>Supplier <small class="muted">(optional)</small></span><input type="text" name="supplier" maxlength="120" value="{{ old('supplier') }}"></label>
                        <button type="submit" class="btn btn-sm">Add delivery</button>
                    </form>
                @endcan
            </div>
        </aside>
    </div>
@endsection
