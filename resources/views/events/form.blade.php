@extends('layouts.app')

@section('title', $event->exists ? 'Edit event' : 'Add an event')

@section('content')
    <a href="{{ $event->exists ? route('events.show', $event) : route('events.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $event->exists ? $event->title : 'Events' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $event->exists ? 'Edit event' : 'Add an event' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $event->exists ? route('events.update', $event) : route('events.store') }}" class="narrow-form">
        @csrf
        @if ($event->exists) @method('PUT') @endif
        <div class="card">
            <label class="field">
                <span>Event</span>
                <input type="text" name="title" maxlength="150" required value="{{ old('title', $event->title) }}" placeholder="e.g. Summer barbecue" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Starts</span>
                    <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', $event->starts_at?->format('Y-m-d\TH:i')) }}" @error('starts_at') aria-invalid="true" @enderror>
                    @error('starts_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Ends <small class="muted">(optional)</small></span>
                    <input type="datetime-local" name="ends_at" value="{{ old('ends_at', $event->ends_at?->format('Y-m-d\TH:i')) }}" @error('ends_at') aria-invalid="true" @enderror>
                    @error('ends_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Where <small class="muted">(optional)</small></span>
                <input type="text" name="location" maxlength="150" value="{{ old('location', $event->location) }}" placeholder="e.g. Canteen" @error('location') aria-invalid="true" @enderror>
                @error('location') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Places <small class="muted">(blank for no limit)</small></span>
                    <input type="number" name="capacity" min="1" max="5000" value="{{ old('capacity', $event->capacity) }}" @error('capacity') aria-invalid="true" @enderror>
                    @error('capacity') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Sign-ups close <small class="muted">(blank: when it starts)</small></span>
                    <input type="datetime-local" name="signups_close_at" value="{{ old('signups_close_at', $event->signups_close_at?->format('Y-m-d\TH:i')) }}" @error('signups_close_at') aria-invalid="true" @enderror>
                    @error('signups_close_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Question for people signing up <small class="muted">(optional)</small></span>
                <input type="text" name="ask" maxlength="150" value="{{ old('ask', $event->ask) }}" placeholder="e.g. Any dietary needs?" @error('ask') aria-invalid="true" @enderror>
                @error('ask') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Details <small class="muted">(optional)</small></span>
                <textarea name="description" rows="6" maxlength="5000">{{ old('description', $event->description) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">{{ $event->exists ? 'Save' : 'Add event' }}</button>
        </div>
    </form>
@endsection
