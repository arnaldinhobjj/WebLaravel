@extends('layouts.app')

@section('title', 'Pool vehicles')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Pool vehicles</h2>
            <p class="page-sub">Book a company vehicle that nobody drives regularly, for up to {{ \App\Models\VehicleBooking::MAX_HOURS }} hours at a time.</p>
        </div>
    </div>

    <nav class="tabs desk-days" aria-label="Day">
        @foreach ($days as $option)
            <a href="{{ route('pool-vehicles.index', ['date' => $option->toDateString()]) }}" @class(['tab', 'is-active' => $option->isSameDay($day)]) @if ($option->isSameDay($day)) aria-current="page" @endif>
                {{ $option->isToday() ? 'Today' : $option->format('D j') }}
            </a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">{{ $day->format('l j F') }}</h3>
            @if ($vehicles->isEmpty())
                <div class="empty-state"><p><strong>There are no pool vehicles.</strong></p><p class="muted">A vehicle in use with no usual driver is a pool vehicle.</p></div>
            @endif
            @foreach ($vehicles as $vehicle)
                <div class="card dock-day" id="vehicle-{{ $vehicle->id }}">
                    <div class="dock-head">
                        <strong class="registration">{{ $vehicle->registration }}</strong>
                        <span>{{ $vehicle->make_model }}</span>
                        <span class="muted small">{{ $vehicle->kindLabel() }}</span>
                    </div>
                    @if ($vehicle->bookings->isEmpty())
                        <p class="muted small">Free all day.</p>
                    @else
                        <ul class="dock-slots">
                            @foreach ($vehicle->bookings as $booking)
                                <li class="dock-slot">
                                    <span class="dock-time">{{ $booking->when($day) }}</span>
                                    <span><strong>{{ $booking->user->name }}</strong> · {{ $booking->purpose }}</span>
                                    <span class="row-actions">
                                        @if ($booking->ends_at->isFuture() && ($booking->user_id === auth()->id() || auth()->user()->can('fleet.edit')))
                                            <form method="POST" action="{{ route('pool-vehicles.destroy', $booking) }}" data-confirm="Cancel this booking?">@csrf @method('DELETE')<button type="submit" class="link-btn small">Cancel</button></form>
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
            @if ($vehicles->isNotEmpty())
                <form method="POST" action="{{ route('pool-vehicles.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Book a vehicle</h3>
                    <label class="field">
                        <span>Vehicle</span>
                        <select name="vehicle_id" required>
                            @foreach ($vehicles as $vehicle)
                                <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id') === (string) $vehicle->id)>{{ $vehicle->registration }} · {{ $vehicle->make_model }}</option>
                            @endforeach
                        </select>
                        @error('vehicle_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>From</span>
                        <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $day->setTime(9, 0)->format('Y-m-d\TH:i')) }}" @error('starts_at') aria-invalid="true" @enderror>
                        @error('starts_at') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Until</span>
                        <input type="datetime-local" name="ends_at" required value="{{ old('ends_at', $day->setTime(17, 0)->format('Y-m-d\TH:i')) }}" @error('ends_at') aria-invalid="true" @enderror>
                        @error('ends_at') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What for</span>
                        <input type="text" name="purpose" maxlength="160" required value="{{ old('purpose') }}" placeholder="e.g. Site visit to Bracken Timber" @error('purpose') aria-invalid="true" @enderror>
                        @error('purpose') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Book</button>
                </form>
            @endif
            <div class="card">
                <h3 class="sub-title">Your bookings</h3>
                @if ($mine->isEmpty())
                    <p class="muted">None coming up.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($mine as $booking)
                            <li><strong>{{ $booking->vehicle->registration }}</strong> · {{ $booking->when() }}<br><span class="muted small">{{ $booking->purpose }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </aside>
    </div>
@endsection
