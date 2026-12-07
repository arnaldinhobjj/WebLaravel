@extends('layouts.app')

@section('title', $key->exists ? 'Edit '.$key->code : 'Add a key')

@section('content')
    <a href="{{ $key->exists ? route('keys.show', $key) : route('keys.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $key->exists ? $key->code : 'Keys' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $key->exists ? 'Edit '.$key->code : 'Add a key' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $key->exists ? route('keys.update', $key) : route('keys.store') }}" class="narrow-form">
        @csrf
        @if ($key->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Key number</span>
                    <input type="text" name="code" maxlength="20" required value="{{ old('code', $key->code) }}" placeholder="e.g. K-014" @error('code') aria-invalid="true" @enderror>
                    @error('code') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Copies</span>
                    <input type="number" name="copies" min="1" max="{{ \App\Models\SiteKey::MAX_COPIES }}" required value="{{ old('copies', $key->copies) }}" @error('copies') aria-invalid="true" @enderror>
                    @error('copies') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>What it opens</span>
                <input type="text" name="opens" maxlength="160" required value="{{ old('opens', $key->opens) }}" placeholder="e.g. Server room, door C1.12" @error('opens') aria-invalid="true" @enderror>
                @error('opens') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">Not in a building</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}" @selected((string) old('building_id', $key->building_id) === (string) $building->id)>{{ $building->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Kept in <small>(optional)</small></span>
                    <input type="text" name="kept_in" maxlength="80" value="{{ old('kept_in', $key->kept_in) }}" placeholder="e.g. Gatehouse key safe, hook 14">
                </label>
            </div>
            <label class="check"><input type="hidden" name="restricted" value="0"><input type="checkbox" name="restricted" value="1" @checked(old('restricted', $key->restricted))> Restricted: only give it out with a manager’s say-so</label>
            <label class="field">
                <span>Notes <small>(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="2000">{{ old('notes', $key->notes) }}</textarea>
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $key->exists ? route('keys.show', $key) : route('keys.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $key->exists ? 'Save' : 'Add key' }}</button>
        </div>
    </form>
@endsection
