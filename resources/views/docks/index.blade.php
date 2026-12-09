@extends('layouts.app')

@section('title', 'Loading docks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Loading docks</h2>
            <p class="page-sub">Hauliers’ slots for deliveries and collections, on the quarter hour, up to {{ \App\Models\DockBooking::MAX_HOURS }} hours each.</p>
        </div>
    </div>

    <nav class="tabs desk-days" aria-label="Day">
        @foreach ($days as $option)
            <a href="{{ route('docks.index', ['date' => $option->toDateString()]) }}" @class(['tab', 'is-active' => $option->isSameDay($day)]) @if ($option->isSameDay($day)) aria-current="page" @endif>
                {{ $option->isToday() ? 'Today' : ($option->isYesterday() ? 'Yesterday' : $option->format('D j')) }}
            </a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">{{ $day->format('l j F') }}</h3>
            @if ($docks->isEmpty())
                <div class="empty-state"><p><strong>No docks set up yet.</strong></p></div>
            @endif
            @foreach ($docks as $dock)
                <div @class(['card', 'dock-day', 'is-off' => $dock->out_of_use]) id="dock-{{ $dock->id }}">
                    <div class="dock-head">
                        <strong>{{ $dock->name }}</strong>
                        @if ($dock->building) <span class="muted small">{{ $dock->building->name }}</span> @endif
                        @if ($dock->out_of_use) <span class="pill status-closed">Out of use</span> @endif
                        @can('docks.edit')
                            <form method="POST" action="{{ route('docks.toggle', $dock) }}" class="dock-toggle">
                                @csrf
                                <button type="submit" class="link-btn small muted">{{ $dock->out_of_use ? 'Back in use' : 'Out of use' }}</button>
                            </form>
                        @endcan
                    </div>
                    @if ($dock->bookings->isEmpty())
                        <p class="muted small">Nothing booked.</p>
                    @else
                        <ul class="dock-slots">
                            @foreach ($dock->bookings as $booking)
                                @php $state = $booking->state(); @endphp
                                <li @class(['dock-slot', 'is-'.$state]) id="dock-booking-{{ $booking->id }}">
                                    <span class="dock-time">{{ $booking->timeRange() }}</span>
                                    <span class="dock-what">
                                        <strong>{{ $booking->haulier }}</strong> · {{ $booking->kindLabel() }}@if ($booking->reference) · {{ $booking->reference }}@endif
                                        <br><span class="muted small">
                                            @switch($state)
                                                @case('departed') Arrived {{ $booking->arrived_at->format('H:i') }}, left {{ $booking->departed_at->format('H:i') }} @break
                                                @case('on_dock') On the dock since {{ $booking->arrived_at->format('H:i') }} @break
                                                @case('no_show') Didn’t arrive @break
                                                @default Booked by {{ $booking->user?->name ?? '—' }}
                                            @endswitch
                                        </span>
                                    </span>
                                    <span class="row-actions">
                                        @can('docks.edit')
                                            @if ($state === 'booked' || ($state === 'no_show' && $booking->starts_at->isToday()))
                                                <form method="POST" action="{{ route('docks.arrive', $booking) }}">@csrf<button type="submit" class="btn btn-sm btn-primary">Arrived</button></form>
                                            @elseif ($state === 'on_dock')
                                                <form method="POST" action="{{ route('docks.depart', $booking) }}">@csrf<button type="submit" class="btn btn-sm">Left</button></form>
                                            @endif
                                        @endcan
                                        @if ($booking->arrived_at === null && $booking->ends_at->isFuture() && ($booking->user_id === auth()->id() || auth()->user()->can('docks.edit')))
                                            <form method="POST" action="{{ route('docks.cancel', $booking) }}" data-confirm="Cancel {{ $booking->haulier }}’s slot?">@csrf @method('DELETE')<button type="submit" class="link-btn small">Cancel</button></form>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

        <aside class="ticket-sidebar">
            @can('docks.create')
                <form method="POST" action="{{ route('docks.book') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Book a slot</h3>
                    <label class="field">
                        <span>Dock</span>
                        <select name="loading_dock_id" required>
                            @foreach ($docks->where('out_of_use', false) as $dock)
                                <option value="{{ $dock->id }}" @selected((string) old('loading_dock_id') === (string) $dock->id)>{{ $dock->name }}</option>
                            @endforeach
                        </select>
                        @error('loading_dock_id', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>For</span>
                            <select name="kind">
                                @foreach (\App\Models\DockBooking::KINDS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('kind') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Reference <small class="muted">(optional)</small></span>
                            <input type="text" name="reference" maxlength="60" value="{{ old('reference') }}" placeholder="PO or job">
                        </label>
                    </div>
                    <label class="field">
                        <span>Haulier</span>
                        <input type="text" name="haulier" maxlength="120" required value="{{ old('haulier') }}" @error('haulier', 'booking') aria-invalid="true" @enderror>
                        @error('haulier', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="date" required min="{{ today()->toDateString() }}" value="{{ old('date', $day->isPast() && ! $day->isToday() ? today()->toDateString() : $day->toDateString()) }}" @error('date', 'booking') aria-invalid="true" @enderror>
                        @error('date', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>From</span>
                            <input type="time" name="from" step="900" required value="{{ old('from', '08:00') }}" @error('from', 'booking') aria-invalid="true" @enderror>
                        </label>
                        <label class="field">
                            <span>To</span>
                            <input type="time" name="to" step="900" required value="{{ old('to', '09:00') }}" @error('to', 'booking') aria-invalid="true" @enderror>
                        </label>
                    </div>
                    @error('from', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    @error('to', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    <button type="submit" class="btn btn-primary">Book slot</button>
                </form>
            @endcan
            @can('docks.edit')
                <form method="POST" action="{{ route('docks.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a dock</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="60" required value="{{ old('name') }}" placeholder="e.g. Dock 3" @error('name', 'dock') aria-invalid="true" @enderror>
                        @error('name', 'dock') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}">{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Add dock</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
