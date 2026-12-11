@extends('layouts.app')

@section('title', 'EV charging')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">EV charging</h2>
            <p class="page-sub">Book a charger for up to {{ \App\Models\EvChargerBooking::MAX_HOURS }} hours, one slot a day, so everyone gets a turn. Move your car when your slot ends.</p>
        </div>
    </div>

    <nav class="tabs desk-days" aria-label="Day">
        @foreach ($days as $option)
            <a href="{{ route('ev-charging.index', ['date' => $option->toDateString()]) }}" @class(['tab', 'is-active' => $option->isSameDay($day)]) @if ($option->isSameDay($day)) aria-current="page" @endif>
                {{ $option->isToday() ? 'Today' : $option->format('D j') }}
            </a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">{{ $day->format('l j F') }}</h3>
            @if ($chargers->isEmpty())
                <div class="empty-state"><p><strong>No chargers have been added yet.</strong></p></div>
            @endif
            @foreach ($chargers as $charger)
                <div @class(['card', 'dock-day', 'is-muted' => $charger->out_of_use]) id="charger-{{ $charger->id }}">
                    <div class="dock-head">
                        <strong>{{ $charger->name }}</strong>
                        @if ($charger->location) <span>{{ $charger->location }}</span> @endif
                        @if ($charger->power_kw) <span class="muted small">{{ rtrim(rtrim(number_format($charger->power_kw, 1), '0'), '.') }} kW</span> @endif
                        @if ($charger->out_of_use) <span class="pill pill-fail">Out of use</span> @endif
                        @can('ev_charging.edit')
                            <form method="POST" action="{{ route('ev-charging.chargers.toggle', $charger) }}" class="inline-form">@csrf<button type="submit" class="link-btn small">{{ $charger->out_of_use ? 'Back in use' : 'Out of use' }}</button></form>
                        @endcan
                    </div>
                    @if ($charger->bookings->isEmpty())
                        <p class="muted small">Free all day.</p>
                    @else
                        <ul class="dock-slots">
                            @foreach ($charger->bookings as $booking)
                                <li class="dock-slot">
                                    <span class="dock-time">{{ $booking->when($day) }}</span>
                                    <span><strong>{{ $booking->user->name }}</strong>@if ($booking->registration) · <span class="registration">{{ $booking->registration }}</span>@endif</span>
                                    <span class="row-actions">
                                        @if ($booking->ends_at->isFuture() && ($booking->user_id === auth()->id() || auth()->user()->can('ev_charging.edit')))
                                            <form method="POST" action="{{ route('ev-charging.destroy', $booking) }}" data-confirm="Cancel this slot?">@csrf @method('DELETE')<button type="submit" class="link-btn small">Cancel</button></form>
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
            @php $bookable = $chargers->where('out_of_use', false); @endphp
            @if ($bookable->isNotEmpty())
                @can('ev_charging.create')
                    <form method="POST" action="{{ route('ev-charging.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Book a charger</h3>
                        <label class="field">
                            <span>Charger</span>
                            <select name="ev_charger_id" required>
                                @foreach ($bookable as $charger)
                                    <option value="{{ $charger->id }}" @selected((string) old('ev_charger_id') === (string) $charger->id)>{{ $charger->name }}</option>
                                @endforeach
                            </select>
                            @error('ev_charger_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>From</span>
                            <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $day->setTime(9, 0)->format('Y-m-d\TH:i')) }}" @error('starts_at') aria-invalid="true" @enderror>
                            @error('starts_at') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Until</span>
                            <input type="datetime-local" name="ends_at" required value="{{ old('ends_at', $day->setTime(12, 0)->format('Y-m-d\TH:i')) }}" @error('ends_at') aria-invalid="true" @enderror>
                            @error('ends_at') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Registration <small class="muted">(optional)</small></span>
                            <input type="text" name="registration" maxlength="12" value="{{ old('registration') }}" placeholder="e.g. AB12 CDE">
                            @error('registration') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Book</button>
                    </form>
                @endcan
            @endif
            <div class="card">
                <h3 class="sub-title">Your slots</h3>
                @if ($mine->isEmpty())
                    <p class="muted">None coming up.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($mine as $booking)
                            <li><strong>{{ $booking->charger->name }}</strong> · {{ $booking->when() }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @can('ev_charging.edit')
                <form method="POST" action="{{ route('ev-charging.chargers.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a charger</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Bay 1" @error('name', 'charger') aria-invalid="true" @enderror>
                        @error('name', 'charger') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Where <small class="muted">(optional)</small></span>
                            <input type="text" name="location" maxlength="120" value="{{ old('location') }}">
                        </label>
                        <label class="field">
                            <span>kW <small class="muted">(optional)</small></span>
                            <input type="number" name="power_kw" min="1" max="400" step="0.1" value="{{ old('power_kw') }}">
                            @error('power_kw', 'charger') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <button type="submit" class="btn btn-sm">Add charger</button>
                </form>
            @endcan
        </aside>
    </div>
@endsection
