@extends('layouts.app')

@section('title', 'Book a room')

@section('content')
    <a href="{{ route('rooms.index', ['date' => $date]) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Rooms</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Book a room</h2>
            <p class="page-sub">In steps of {{ \App\Models\RoomBooking::STEP_MINUTES }} minutes, up to {{ \App\Models\RoomBooking::MAX_HOURS }} hours.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('rooms.bookings.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <label class="field">
                <span>Room</span>
                <select name="room_id" required @error('room_id') aria-invalid="true" @enderror>
                    <option value="">Choose…</option>
                    @foreach ($rooms as $room)
                        <option value="{{ $room->id }}" @selected((string) old('room_id', $roomId) === (string) $room->id)>{{ $room->name }}{{ $room->capacity ? " ({$room->capacity})" : '' }}</option>
                    @endforeach
                </select>
                @error('room_id') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>What for</span>
                <input type="text" name="title" maxlength="120" required value="{{ old('title') }}" placeholder="e.g. Weekly safety meeting" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Day</span>
                    <input type="date" name="date" required min="{{ today()->toDateString() }}" value="{{ old('date', $date) }}">
                    @error('date') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>From</span>
                    <input type="time" name="from" required step="900" value="{{ old('from', $from) }}" @error('from') aria-invalid="true" @enderror>
                </label>
                <label class="field">
                    <span>To</span>
                    <input type="time" name="to" required step="900" value="{{ old('to', $to) }}" @error('to') aria-invalid="true" @enderror>
                </label>
            </div>
            @error('from') <p class="field-error">{{ $message }}</p> @enderror
            @error('to') <p class="field-error">{{ $message }}</p> @enderror
            <label class="field">
                <span>Repeat</span>
                <select name="weeks">
                    <option value="1">Just this once</option>
                    @foreach (range(2, \App\Models\RoomBooking::MAX_WEEKS) as $weeks)
                        <option value="{{ $weeks }}" @selected((int) old('weeks') === $weeks)>Same time every week, {{ $weeks }} weeks</option>
                    @endforeach
                </select>
                <small class="muted">Weeks when the room is already taken are skipped.</small>
                @error('weeks') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ route('rooms.index', ['date' => $date]) }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Book</button>
        </div>
    </form>
@endsection
