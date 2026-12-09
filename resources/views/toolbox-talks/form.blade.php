@extends('layouts.app')

@section('title', 'Record a toolbox talk')

@section('content')
    <a href="{{ route('toolbox-talks.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Toolbox talks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Record a toolbox talk</h2>
        </div>
    </div>

    <form method="POST" action="{{ route('toolbox-talks.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <label class="field">
                <span>Topic</span>
                <input type="text" name="topic" maxlength="160" required value="{{ old('topic') }}" placeholder="e.g. Working at height on the mezzanine" @error('topic') aria-invalid="true" @enderror>
                @error('topic') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Date</span>
                    <input type="date" name="given_on" required max="{{ today()->toDateString() }}" value="{{ old('given_on', $talk->given_on->toDateString()) }}" @error('given_on') aria-invalid="true" @enderror>
                    @error('given_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Given by</span>
                    <select name="given_by_id" required>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('given_by_id', $talk->given_by_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Where <small class="muted">(optional)</small></span>
                    <input type="text" name="location" maxlength="120" value="{{ old('location') }}" placeholder="e.g. Goods in">
                </label>
            </div>
            <fieldset class="field check-list attendee-list">
                <legend>Who heard it</legend>
                @php $ticked = array_map('intval', old('attendees', [])); @endphp
                @foreach ($people as $person)
                    <label class="check"><input type="checkbox" name="attendees[]" value="{{ $person->id }}" @checked(in_array($person->id, $ticked, true))> {{ $person->name }}</label>
                @endforeach
            </fieldset>
            @error('attendees') <p class="field-error">{{ $message }}</p> @enderror
            <label class="field">
                <span>Key points <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="6" maxlength="5000">{{ old('notes') }}</textarea>
            </label>
            <button type="submit" class="btn btn-primary">Record talk</button>
        </div>
    </form>
@endsection
