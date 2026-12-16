@extends('layouts.app')

@section('title', $vehicle->exists ? 'Edit '.$vehicle->registration : 'Add a vehicle')

@section('content')
    <a href="{{ $vehicle->exists ? route('fleet.show', $vehicle) : route('fleet.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $vehicle->exists ? $vehicle->registration : 'Fleet' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $vehicle->exists ? 'Edit '.$vehicle->registration : 'Add a vehicle' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $vehicle->exists ? route('fleet.update', $vehicle) : route('fleet.store') }}" class="narrow-form">
        @csrf
        @if ($vehicle->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Registration</span>
                    <input type="text" name="registration" maxlength="14" required value="{{ old('registration', $vehicle->registration) }}" placeholder="e.g. LK70 PRN" @error('registration') aria-invalid="true" @enderror>
                    @error('registration') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Make and model</span>
                    <input type="text" name="make_model" maxlength="80" required value="{{ old('make_model', $vehicle->make_model) }}" placeholder="e.g. Ford Transit Custom" @error('make_model') aria-invalid="true" @enderror>
                    @error('make_model') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Kind</span>
                    <select name="kind" required>
                        @foreach (\App\Models\Vehicle::KINDS as $value => $label)
                            <option value="{{ $value }}" @selected(old('kind', $vehicle->kind) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Status</span>
                    <select name="status" required>
                        @foreach (\App\Models\Vehicle::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $vehicle->status) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>Usual driver</span>
                <select name="user_id">
                    <option value="">Pool vehicle</option>
                    @foreach ($people as $person)
                        <option value="{{ $person->id }}" @selected((string) old('user_id', $vehicle->user_id) === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>MOT due <small>(optional)</small></span>
                    <input type="date" name="mot_due_on" value="{{ old('mot_due_on', $vehicle->mot_due_on?->toDateString()) }}">
                </label>
                <label class="field">
                    <span>Service due <small>(optional)</small></span>
                    <input type="date" name="service_due_on" value="{{ old('service_due_on', $vehicle->service_due_on?->toDateString()) }}">
                </label>
            </div>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $vehicle->notes) }}</textarea>
            </label>
        </div>
        <x-custom-fields area="vehicles" :record="$vehicle" />
        <div class="form-actions">
            <a href="{{ $vehicle->exists ? route('fleet.show', $vehicle) : route('fleet.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $vehicle->exists ? 'Save' : 'Add vehicle' }}</button>
        </div>
    </form>
@endsection
