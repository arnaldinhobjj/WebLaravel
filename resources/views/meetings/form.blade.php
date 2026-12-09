@extends('layouts.app')

@section('title', $meeting->exists ? 'Edit meeting' : 'Write up a meeting')

@section('content')
    <a href="{{ $meeting->exists ? route('meetings.show', $meeting) : route('meetings.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $meeting->exists ? $meeting->title : 'Meetings' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $meeting->exists ? 'Edit meeting' : 'Write up a meeting' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $meeting->exists ? route('meetings.update', $meeting) : route('meetings.store') }}" class="narrow-form">
        @csrf
        @if ($meeting->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Meeting</span>
                    <input type="text" name="title" maxlength="160" required value="{{ old('title', $meeting->title) }}" placeholder="e.g. Weekly safety meeting" @error('title') aria-invalid="true" @enderror>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Date</span>
                    <input type="date" name="held_on" required max="{{ today()->toDateString() }}" value="{{ old('held_on', $meeting->held_on?->toDateString()) }}" @error('held_on') aria-invalid="true" @enderror>
                    @error('held_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <fieldset class="field check-list attendee-list">
                <legend>Who was there</legend>
                @php $ticked = array_map('intval', old('attendees', $attending)); @endphp
                @foreach ($people as $person)
                    <label class="check"><input type="checkbox" name="attendees[]" value="{{ $person->id }}" @checked(in_array($person->id, $ticked, true))> {{ $person->name }}</label>
                @endforeach
            </fieldset>
            <label class="field">
                <span>Notes <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="10" maxlength="20000" placeholder="What was discussed and decided">{{ old('notes', $meeting->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">{{ $meeting->exists ? 'Save' : 'Save meeting' }}</button>
        </div>
    </form>
@endsection
