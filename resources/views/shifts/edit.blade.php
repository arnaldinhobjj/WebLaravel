@extends('layouts.app')

@section('title', 'Edit shift')

@section('content')
    <p><a href="{{ route('shifts.index', ['week' => $shift->starts_at->copy()->startOfWeek()->toDateString()]) }}" class="back-link"><x-icon name="arrow-left" :size="14" /> Shifts</a></p>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $shift->user->name }}</h2>
            <p class="page-sub">{{ $shift->starts_at->format('l j F') }}, {{ $shift->timeRange() }}</p>
        </div>
    </div>

    <form method="POST" action="{{ route('shifts.update', $shift) }}" class="narrow-form">
        @csrf
        @method('PUT')
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Person</span>
                    <select name="user_id" required>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('user_id', $shift->user_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Day</span>
                    <input type="date" name="date" required value="{{ old('date', $shift->starts_at->toDateString()) }}">
                    @error('date') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>From</span>
                    <input type="time" name="start" required value="{{ old('start', $shift->starts_at->format('H:i')) }}">
                    @error('start') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>To <small>(earlier than From = next day)</small></span>
                    <input type="time" name="end" required value="{{ old('end', $shift->ends_at->format('H:i')) }}">
                    @error('end') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Position <small>(optional)</small></span>
                    <input type="text" name="position" maxlength="60" list="shift-positions" value="{{ old('position', $shift->position) }}">
                    @error('position') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Note <small>(optional)</small></span>
                    <input type="text" name="note" maxlength="200" value="{{ old('note', $shift->note) }}">
                    @error('note') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <datalist id="shift-positions">
                @foreach ($positions as $position)
                    <option value="{{ $position }}">
                @endforeach
            </datalist>
        </div>
        <div class="form-actions">
            <a href="{{ route('shifts.index', ['week' => $shift->starts_at->copy()->startOfWeek()->toDateString()]) }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>

    @can('shifts.delete')
        <form method="POST" action="{{ route('shifts.destroy', $shift) }}" data-confirm="Remove this shift from the rota?" class="narrow-form">
            @csrf
            @method('DELETE')
            <p><button type="submit" class="link-btn danger">Remove this shift</button></p>
        </form>
    @endcan
@endsection
