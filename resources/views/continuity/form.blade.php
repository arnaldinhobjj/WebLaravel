@extends('layouts.app')

@section('title', $plan->exists ? 'Edit plan' : 'Write a plan')

@section('content')
    <a href="{{ $plan->exists ? route('continuity.show', $plan) : route('continuity.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $plan->exists ? $plan->title : 'Continuity plans' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $plan->exists ? 'Edit plan' : 'Write a plan' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $plan->exists ? route('continuity.update', $plan) : route('continuity.store') }}" class="narrow-form">
        @csrf
        @if ($plan->exists) @method('PUT') @endif
        <div class="card">
            <label class="field">
                <span>Plan</span>
                <input type="text" name="title" required maxlength="150" placeholder="e.g. Loss of the main warehouse" value="{{ old('title', $plan->title) }}" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>When it’s used</span>
                <textarea name="scenario" rows="2" required maxlength="1000" @error('scenario') aria-invalid="true" @enderror>{{ old('scenario', $plan->scenario) }}</textarea>
                @error('scenario') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Owner</span>
                    <select name="owner_id">
                        <option value="">—</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $plan->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Back working within (hours)</span>
                    <input type="number" name="recovery_hours" required min="1" max="2000" value="{{ old('recovery_hours', $plan->recovery_hours) }}" @error('recovery_hours') aria-invalid="true" @enderror>
                    @error('recovery_hours') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Test every (months)</span>
                    <input type="number" name="test_every_months" required min="1" max="36" value="{{ old('test_every_months', $plan->test_every_months) }}" @error('test_every_months') aria-invalid="true" @enderror>
                    @error('test_every_months') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>First steps</span>
                <textarea name="first_steps" rows="6" required maxlength="5000" placeholder="One step per line" @error('first_steps') aria-invalid="true" @enderror>{{ old('first_steps', $plan->first_steps) }}</textarea>
                @error('first_steps') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Who to call <small class="muted">(optional)</small></span>
                <textarea name="contacts" rows="3" maxlength="1000">{{ old('contacts', $plan->contacts) }}</textarea>
            </label>
            <label class="field">
                <span>Where or how we carry on <small class="muted">(optional)</small></span>
                <textarea name="fallback" rows="3" maxlength="1000">{{ old('fallback', $plan->fallback) }}</textarea>
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save</button>
        </div>
    </form>
@endsection
