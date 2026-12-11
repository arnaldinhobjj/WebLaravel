@extends('layouts.app')

@section('title', 'Yard')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Yard</h2>
            <p class="page-sub">Trailers in the yard: check them in at the gate, move them onto the docks and check them out when they leave. Hauliers charge for trailers kept waiting, so anything here over {{ \App\Models\YardTrailer::DWELL_HOURS }} hours is flagged.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">In the yard</span>
            <strong>{{ $onYard->count() }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">On a dock</span>
            <strong>{{ $onDocks }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Loaded, waiting to unload</span>
            <strong>{{ $waitingToUnload }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $overstaying > 0])>
            <span class="muted">Over {{ \App\Models\YardTrailer::DWELL_HOURS }} hours</span>
            <strong>{{ $overstaying }}</strong>
        </div>
    </div>

    <nav class="tabs" aria-label="Yard">
        @foreach (\App\Http\Controllers\YardController::TABS as $key => $label)
            <a href="{{ route('yard.index', ['tab' => $key, 'building' => $building?->id]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($buildings->count() > 1)
        <form method="GET" action="{{ route('yard.index') }}" class="filters" data-auto-submit>
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label class="field">
                <span>Site</span>
                <select name="building">
                    <option value="">All sites</option>
                    @foreach ($buildings as $choice)
                        <option value="{{ $choice->id }}" @selected($building?->id === $choice->id)>{{ $choice->name }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    @endif

    <div @class(['ticket-layout' => $tab === 'yard' && auth()->user()->can('yard.create')])>
        <div>
            @if ($tab === 'history')
                @if ($left->isEmpty())
                    <div class="empty-state"><p><strong>No trailers have left yet.</strong></p></div>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Trailer</th><th>Site</th><th>In</th><th>Out</th><th>Stood</th><th>Seal out</th></tr></thead>
                            <tbody>
                                @foreach ($left as $trailer)
                                    <tr>
                                        <td><strong>{{ $trailer->trailer_number }}</strong> <div class="muted small">{{ $trailer->haulier }}</div></td>
                                        <td>{{ $trailer->building?->name }}</td>
                                        <td class="nowrap">{{ $trailer->arrived_at->format('D j M, H:i') }}</td>
                                        <td class="nowrap">{{ $trailer->departed_at->format('D j M, H:i') }}@if ($trailer->checkedOutBy) <div class="muted small">{{ $trailer->checkedOutBy->name }}</div> @endif</td>
                                        <td class="nowrap">{{ $trailer->dwell() }}</td>
                                        <td>{{ $trailer->departure_seal ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{ $left->links() }}
                @endif
            @elseif ($onYard->isEmpty())
                <div class="empty-state"><p><strong>The yard is empty.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Trailer</th><th>Where</th><th>For</th><th>Arrived</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($onYard as $trailer)
                                <tr id="trailer-{{ $trailer->id }}">
                                    <td><strong>{{ $trailer->trailer_number }}</strong> <div class="muted small">{{ $trailer->haulier }}</div></td>
                                    <td>
                                        {{ $trailer->building?->name }}@if ($trailer->bay) · bay {{ $trailer->bay }}@endif
                                        @if ($trailer->dock) <div><span class="pill pill-pass">On {{ $trailer->dock->name }}</span></div> @endif
                                    </td>
                                    <td>{{ \App\Models\YardTrailer::PURPOSES[$trailer->purpose] }} <div class="muted small">{{ \App\Models\YardTrailer::LOADS[$trailer->load] }}@if ($trailer->seal_number) · seal {{ $trailer->seal_number }}@endif</div></td>
                                    <td class="nowrap">
                                        {{ $trailer->arrived_at->format('D j M, H:i') }}
                                        @if ($trailer->isOverstaying()) <div class="due-badge is-overdue">{{ $trailer->dwell() }}</div> @else <div class="muted small">{{ $trailer->dwell() }}</div> @endif
                                    </td>
                                    <td>
                                        @can('yard.edit')
                                            @php($bag = 'move'.$trailer->id)
                                            <details class="action-done" @if ($errors->getBag($bag)->any()) open @endif>
                                                <summary class="link-btn small">Move</summary>
                                                <form method="POST" action="{{ route('yard.update', $trailer) }}" class="action-done-form rtw-form">
                                                    @csrf @method('PUT')
                                                    <label class="field">
                                                        <span>Dock</span>
                                                        <select name="loading_dock_id" @error('loading_dock_id', $bag) aria-invalid="true" @enderror>
                                                            <option value="">In the yard</option>
                                                            @foreach ($docks->where('building_id', $trailer->building_id) as $dock)
                                                                <option value="{{ $dock->id }}" @selected((int) ($errors->getBag($bag)->any() ? old('loading_dock_id') : $trailer->loading_dock_id) === $dock->id)>{{ $dock->name }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('loading_dock_id', $bag) <p class="field-error">{{ $message }}</p> @enderror
                                                    </label>
                                                    <label class="field">
                                                        <span>Bay</span>
                                                        <input type="text" name="bay" maxlength="20" value="{{ $trailer->bay }}">
                                                    </label>
                                                    <label class="field">
                                                        <span>Load</span>
                                                        <select name="load">
                                                            @foreach (\App\Models\YardTrailer::LOADS as $key => $label)
                                                                <option value="{{ $key }}" @selected($trailer->load === $key)>{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <label class="field">
                                                        <span>Seal</span>
                                                        <input type="text" name="seal_number" maxlength="30" value="{{ $trailer->seal_number }}">
                                                    </label>
                                                    <button type="submit" class="btn btn-sm">Save</button>
                                                </form>
                                            </details>
                                        @endcan
                                        @can('yard.create')
                                            <details class="action-done">
                                                <summary class="link-btn small">Check out</summary>
                                                <form method="POST" action="{{ route('yard.depart', $trailer) }}" class="action-done-form">
                                                    @csrf
                                                    <label class="field">
                                                        <span>Seal leaving <small class="muted">(optional)</small></span>
                                                        <input type="text" name="departure_seal" maxlength="30">
                                                    </label>
                                                    <button type="submit" class="btn btn-sm">Check out</button>
                                                </form>
                                            </details>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($tab === 'yard')
            @can('yard.create')
                <aside class="ticket-sidebar">
                    <form method="POST" action="{{ route('yard.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Check a trailer in</h3>
                        <label class="field">
                            <span>Trailer number</span>
                            <input type="text" name="trailer_number" maxlength="30" required value="{{ old('trailer_number') }}" @error('trailer_number', 'checkIn') aria-invalid="true" @enderror>
                            @error('trailer_number', 'checkIn') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Haulier</span>
                            <input type="text" name="haulier" maxlength="120" required value="{{ old('haulier') }}" @error('haulier', 'checkIn') aria-invalid="true" @enderror>
                            @error('haulier', 'checkIn') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Site</span>
                                <select name="building_id" required @error('building_id', 'checkIn') aria-invalid="true" @enderror>
                                    @foreach ($buildings as $choice)
                                        <option value="{{ $choice->id }}" @selected((string) old('building_id', $building?->id) === (string) $choice->id)>{{ $choice->name }}</option>
                                    @endforeach
                                </select>
                                @error('building_id', 'checkIn') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Bay <small class="muted">(optional)</small></span>
                                <input type="text" name="bay" maxlength="20" value="{{ old('bay') }}">
                            </label>
                        </div>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>For</span>
                                <select name="purpose" required>
                                    @foreach (\App\Models\YardTrailer::PURPOSES as $key => $label)
                                        <option value="{{ $key }}" @selected(old('purpose', 'inbound') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span>Load</span>
                                <select name="load" required>
                                    @foreach (\App\Models\YardTrailer::LOADS as $key => $label)
                                        <option value="{{ $key }}" @selected(old('load', 'loaded') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <label class="field">
                            <span>Seal number <small class="muted">(optional)</small></span>
                            <input type="text" name="seal_number" maxlength="30" value="{{ old('seal_number') }}">
                        </label>
                        <label class="field">
                            <span>Notes <small class="muted">(optional)</small></span>
                            <input type="text" name="notes" maxlength="300" value="{{ old('notes') }}">
                        </label>
                        <button type="submit" class="btn btn-primary">Check in</button>
                    </form>
                </aside>
            @endcan
        @endif
    </div>
@endsection
