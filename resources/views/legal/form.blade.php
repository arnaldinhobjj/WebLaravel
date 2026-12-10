@extends('layouts.app')

@section('title', $requirement->exists ? 'Edit requirement' : 'Add a requirement')

@section('content')
    <a href="{{ $requirement->exists ? route('legal.show', $requirement) : route('legal.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $requirement->exists ? $requirement->title : 'Legal register' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $requirement->exists ? 'Edit requirement' : 'Add a requirement' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $requirement->exists ? route('legal.update', $requirement) : route('legal.store') }}" class="narrow-form">
        @csrf
        @if ($requirement->exists) @method('PUT') @endif
        <div class="card">
            <label class="field">
                <span>Law or regulation</span>
                <input type="text" name="title" required maxlength="200" placeholder="e.g. Control of Substances Hazardous to Health Regulations 2002" value="{{ old('title', $requirement->title) }}" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>How it applies to us</span>
                <textarea name="applies_how" rows="4" required maxlength="1000" @error('applies_how') aria-invalid="true" @enderror>{{ old('applies_how', $requirement->applies_how) }}</textarea>
                @error('applies_how') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Area</span>
                    <select name="area" required>
                        @foreach (\App\Models\LegalRequirement::AREAS as $key => $label)
                            <option value="{{ $key }}" @selected(old('area', $requirement->area) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Owner</span>
                    <select name="owner_id">
                        <option value="">—</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $requirement->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Evaluate every (months)</span>
                    <input type="number" name="evaluate_every_months" required min="1" max="60" value="{{ old('evaluate_every_months', $requirement->evaluate_every_months) }}" @error('evaluate_every_months') aria-invalid="true" @enderror>
                    @error('evaluate_every_months') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">{{ $requirement->exists ? 'Save' : 'Add it' }}</button>
        </div>
    </form>
@endsection
