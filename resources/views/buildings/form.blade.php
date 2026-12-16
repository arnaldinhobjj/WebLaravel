@extends('layouts.app')

@section('title', $building->exists ? 'Edit '.$building->name : 'New building')

@section('content')
    <a href="{{ $building->exists ? route('buildings.show', $building) : route('buildings.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $building->exists ? $building->name : 'Buildings' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $building->exists ? 'Edit building' : 'New building' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $building->exists ? route('buildings.update', $building) : route('buildings.store') }}" class="narrow-form">
        @csrf
        @if ($building->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $building->name) }}" placeholder="e.g. Building C" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Code <small>(optional)</small></span>
                    <input type="text" name="code" maxlength="20" value="{{ old('code', $building->code) }}" placeholder="e.g. BC" @error('code') aria-invalid="true" @enderror>
                    @error('code') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Floors <small>(optional)</small></span>
                    <input type="number" name="floors" min="0" max="200" value="{{ old('floors', $building->floors) }}" @error('floors') aria-invalid="true" @enderror>
                    @error('floors') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Address <small>(optional)</small></span>
                    <input type="text" name="address" maxlength="255" value="{{ old('address', $building->address) }}" @error('address') aria-invalid="true" @enderror>
                    @error('address') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Facilities contact</span>
                    <select name="contact_id">
                        <option value="">Nobody</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('contact_id', $building->contact_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('contact_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="5" maxlength="5000" placeholder="Opening hours, where the keys are, alarm codes are NOT for here…">{{ old('notes', $building->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <x-custom-fields area="buildings" :record="$building" />
        <div class="form-actions">
            <a href="{{ $building->exists ? route('buildings.show', $building) : route('buildings.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $building->exists ? 'Save' : 'Add building' }}</button>
        </div>
    </form>
@endsection
