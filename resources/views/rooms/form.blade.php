@extends('layouts.app')

@section('title', $room->exists ? 'Edit '.$room->name : 'Add a room')

@section('content')
    <a href="{{ route('rooms.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Rooms</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $room->exists ? 'Edit '.$room->name : 'Add a room' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $room->exists ? route('rooms.update', $room) : route('rooms.store') }}" class="narrow-form">
        @csrf
        @if ($room->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="80" required value="{{ old('name', $room->name) }}" placeholder="e.g. Board room" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Seats <small>(optional)</small></span>
                    <input type="number" name="capacity" min="1" max="1000" value="{{ old('capacity', $room->capacity) }}">
                    @error('capacity') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Building <small>(optional)</small></span>
                <select name="building_id">
                    <option value="">None</option>
                    @foreach ($buildings as $building)
                        <option value="{{ $building->id }}" @selected((string) old('building_id', $room->building_id) === (string) $building->id)>{{ $building->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                <span>Has <small>(optional)</small></span>
                <input type="text" name="features" maxlength="200" value="{{ old('features', $room->features) }}" placeholder="e.g. Screen, video calls, whiteboard">
                @error('features') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="check"><input type="hidden" name="display_hides_titles" value="0"><input type="checkbox" name="display_hides_titles" value="1" @checked(old('display_hides_titles', $room->display_hides_titles))> Keep meetings private on the screen outside: show just “Booked”, not booking titles</label>
        </div>
        <div class="form-actions">
            <a href="{{ route('rooms.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $room->exists ? 'Save' : 'Add' }}</button>
        </div>
    </form>
    @if ($room->exists)
        <div class="card narrow-form room-display-settings">
            <h3 class="sub-title">Screen outside the room</h3>
            <p class="muted small">A tablet or screen by the door shows whether {{ $room->name }} is free, until when, and what’s next today, {{ $room->display_hides_titles ? 'shown as “Booked” (titles are kept private)' : 'by booking title' }}. It needs no sign-in: its secret link is the key, so open it only on that screen.</p>
            @if (session('display_link'))
                <p class="notice" role="status">Open this on the screen now. It won’t be shown again: <code>{{ session('display_link') }}</code></p>
            @endif
            <div class="form-actions">
                <form method="POST" action="{{ route('rooms.display.set-up', $room) }}">
                    @csrf
                    <button type="submit" class="btn">{{ $room->display_token ? 'Make a new link (the old one stops working)' : 'Set up a screen' }}</button>
                </form>
                @if ($room->display_token)
                    <form method="POST" action="{{ route('rooms.display.turn-off', $room) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-btn danger">Turn the screen off</button>
                    </form>
                @endif
            </div>
        </div>
        @can('rooms.delete')
            <form method="POST" action="{{ route('rooms.destroy', $room) }}" data-confirm="Remove {{ $room->name }} and its past bookings?" class="narrow-form">
                @csrf
                @method('DELETE')
                <p><button type="submit" class="link-btn danger">Remove this room</button></p>
            </form>
        @endcan
    @endif
@endsection
