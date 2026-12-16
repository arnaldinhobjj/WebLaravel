@extends('layouts.app')

@section('title', 'Report an incident')

@section('content')
    <a href="{{ route('incidents.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Incidents</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Report an incident</h2>
            <p class="page-sub">Report anything that hurt someone, damaged something, or nearly did. If someone is in danger now, call the emergency number first.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('incidents.store') }}" class="narrow-form" enctype="multipart/form-data">
        @csrf
        <div class="card">
            <label class="field">
                <span>What happened, in a few words</span>
                <input type="text" name="title" maxlength="160" required autofocus value="{{ old('title', request('title')) }}" placeholder="e.g. Pallet fell from rack in aisle 4" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Type</span>
                    <select name="type" required>
                        @foreach (\App\Models\Incident::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', 'near_miss') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Severity</span>
                    <select name="severity" required>
                        @foreach (\App\Models\Incident::SEVERITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('severity', 'low') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('severity') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>When</span>
                    <input type="datetime-local" name="occurred_at" required max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('occurred_at', now()->format('Y-m-d\TH:i')) }}" @error('occurred_at') aria-invalid="true" @enderror>
                    @error('occurred_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None or outside</option>
                        @foreach ($buildings as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('building_id', request('building')) === (string) $choice->id)>{{ $choice->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Where exactly <small>(optional)</small></span>
                    <input type="text" name="location" maxlength="120" value="{{ old('location', request('location')) }}" placeholder="Area, room, gate…" @error('location') aria-invalid="true" @enderror>
                    @error('location') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Description</span>
                <textarea name="description" rows="7" required placeholder="What happened, who was involved, anyone hurt, what was done straight away." @error('description') aria-invalid="true" @enderror>{{ old('description', request('description')) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Photos <small>(optional, up to 10)</small></span>
                <input type="file" name="photos[]" multiple accept="image/*" class="file-picker" data-photo-markup>
                <small class="muted">After choosing a photo you can draw arrows and circles on it to show where the problem is.</small>
                @error('photos') <p class="field-error">{{ $message }}</p> @enderror
                @error('photos.*') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ route('incidents.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Report</button>
        </div>
    </form>
@endsection
