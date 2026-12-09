@extends('layouts.app')

@section('title', 'Water hygiene')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Water hygiene <x-icon name="alert-triangle" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Legionella control. Take each outlet’s temperature monthly (hot {{ \App\Models\WaterOutlet::HOT_MIN }}°C or more, cold {{ \App\Models\WaterOutlet::COLD_MAX }}°C or less) and flush little-used outlets weekly.</p>
        </div>
    </div>

    @if (session('warning'))
        <p class="notice notice-warning" role="alert">{{ session('warning') }}</p>
    @endif

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $attention > 0])>
            <span class="muted">Water outlets</span>
            @if ($outlets->isEmpty())
                <strong>No outlets yet</strong>
            @elseif ($attention > 0)
                <strong>{{ $attention }} {{ str('outlet')->plural($attention) }} {{ $attention === 1 ? 'needs' : 'need' }} attention</strong>
            @else
                <strong>All {{ $outlets->count() }} outlets in order</strong>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($outlets->isEmpty())
                <div class="empty-state">
                    <x-icon name="alert-triangle" :size="28" />
                    <p><strong>No outlets on the log yet.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Outlet</th><th>Temperature</th><th>Flushed</th>@can('water.log')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($outlets as $outlet)
                                <tr id="outlet-{{ $outlet->id }}">
                                    <td class="wide-cell">
                                        <strong>{{ $outlet->name }}</strong>
                                        <br><small class="muted">{{ $outlet->supplyLabel() }}@if ($outlet->building) · {{ $outlet->building->name }}@endif @if ($outlet->little_used) · little used @endif</small>
                                        @can('water.edit')
                                            <form method="POST" action="{{ route('water.outlets.destroy', $outlet) }}" data-confirm="Remove {{ $outlet->name }} and its history?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        @endcan
                                    </td>
                                    <td class="nowrap">
                                        @if ($outlet->lastTemperature)
                                            <span @class(['pill', 'pill-fail' => $outlet->hasBadReading(), 'pill-pass' => ! $outlet->hasBadReading()]) title="Should be {{ $outlet->safeRange() }}">{{ number_format((float) $outlet->lastTemperature->temperature, 1) }}°C</span>
                                            <br><small class="muted">{{ $outlet->lastTemperature->checked_at->format('j M') }}</small>
                                            @if ($outlet->isTemperatureOverdue()) <span class="pill pill-fail">Overdue</span> @endif
                                        @else
                                            <span class="pill pill-fail">Never taken</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        @if (! $outlet->little_used)
                                            <span class="muted">Not needed</span>
                                        @elseif ($outlet->lastFlush)
                                            {{ $outlet->lastFlush->checked_at->format('j M') }}
                                            @if ($outlet->isFlushOverdue()) <span class="pill pill-fail">Overdue</span> @endif
                                        @else
                                            <span class="pill pill-fail">Never</span>
                                        @endif
                                        @if ($outlet->little_used)
                                            @can('water.log')
                                                <form method="POST" action="{{ route('water.flush', $outlet) }}" class="water-flush">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm">Flushed now</button>
                                                </form>
                                            @endcan
                                        @endif
                                    </td>
                                    @can('water.log')
                                        <td class="nowrap"><div class="row-actions">
                                            <form method="POST" action="{{ route('water.temperature', $outlet) }}" class="water-reading">
                                                @csrf
                                                <input type="text" name="temperature" inputmode="decimal" size="4" required placeholder="°C" aria-label="Temperature at {{ $outlet->name }}" @error('temperature', 'outlet'.$outlet->id) aria-invalid="true" @enderror>
                                                <button type="submit" class="btn btn-sm">Record</button>
                                            </form>
                                        </div>
                                        @error('temperature', 'outlet'.$outlet->id) <p class="field-error">{{ $message }}</p> @enderror
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">Recent checks</h3>
            @if ($recent->isEmpty())
                <p class="muted">Nothing recorded yet.</p>
            @else
                <div class="card">
                    <ul class="plain-list">
                        @foreach ($recent as $check)
                            <li>
                                <strong>{{ $check->checked_at->format('D j M, H:i') }}</strong> · {{ $check->outlet->name }} ·
                                @if ($check->kind === 'flush')
                                    flushed
                                @else
                                    <span @class(['danger-text' => $check->outlet->isOutOfRange((float) $check->temperature)])>{{ number_format((float) $check->temperature, 1) }}°C</span>
                                @endif
                                · {{ $check->user?->name ?? 'Someone' }}@if ($check->note) <span class="muted">· {{ $check->note }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        @can('water.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('water.outlets.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add an outlet</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Canteen sink (hot)" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Supply</span>
                        <select name="supply" required>
                            @foreach (\App\Models\WaterOutlet::SUPPLIES as $value => $label)
                                <option value="{{ $value }}" @selected(old('supply', 'hot') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="check">
                        <input type="checkbox" name="little_used" value="1" @checked(old('little_used'))>
                        <span>Little used (flush weekly)</span>
                    </label>
                    <button type="submit" class="btn btn-primary">Add outlet</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
