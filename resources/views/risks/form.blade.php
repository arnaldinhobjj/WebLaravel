@extends('layouts.app')

@section('title', $risk->exists ? 'Edit risk' : 'New risk')

@section('content')
    <a href="{{ $risk->exists ? route('risks.show', $risk) : route('risks.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $risk->exists ? $risk->title : 'Risks' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $risk->exists ? 'Edit risk' : 'New risk' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $risk->exists ? route('risks.update', $risk) : route('risks.store') }}" class="narrow-form">
        @csrf
        @if ($risk->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Risk</span>
                    <input type="text" name="title" maxlength="160" required value="{{ old('title', $risk->title) }}" placeholder="e.g. Forklift strikes a pedestrian in aisle 4" @error('title') aria-invalid="true" @enderror>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Category</span>
                    <select name="category" required>
                        @foreach (\App\Models\Risk::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $risk->category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Likelihood</span>
                    <select name="likelihood" required>
                        @foreach (\App\Models\Risk::LIKELIHOODS as $value => $label)
                            <option value="{{ $value }}" @selected((int) old('likelihood', $risk->likelihood) === $value)>{{ $value }} · {{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Impact</span>
                    <select name="impact" required>
                        @foreach (\App\Models\Risk::IMPACTS as $value => $label)
                            <option value="{{ $value }}" @selected((int) old('impact', $risk->impact) === $value)>{{ $value }} · {{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Owner</span>
                    <select name="owner_id">
                        <option value="">Nobody yet</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $risk->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>What could happen <small>(optional)</small></span>
                <textarea name="description" rows="3" maxlength="5000">{{ old('description', $risk->description) }}</textarea>
            </label>
            <label class="field">
                <span>What we do about it <small>(optional)</small></span>
                <textarea name="mitigation" rows="4" maxlength="5000">{{ old('mitigation', $risk->mitigation) }}</textarea>
            </label>
            <label class="field">
                <span>Next review <small>(optional)</small></span>
                <input type="date" name="review_on" value="{{ old('review_on', $risk->review_on?->toDateString()) }}">
                @error('review_on') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $risk->exists ? route('risks.show', $risk) : route('risks.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $risk->exists ? 'Save' : 'Add' }}</button>
        </div>
    </form>
@endsection
