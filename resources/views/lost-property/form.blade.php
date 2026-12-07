@extends('layouts.app')

@section('title', 'Log a found item')

@section('content')
    <a href="{{ route('lost-property.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lost property</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Log a found item</h2>
            <p class="page-sub">You get a number to write on its tag.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('lost-property.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>What is it?</span>
                    <input type="text" name="description" maxlength="160" required value="{{ old('description') }}" placeholder="e.g. Black rucksack with a red keyring" @error('description') aria-invalid="true" @enderror>
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Kind</span>
                    <select name="category" required>
                        @foreach (\App\Models\LostItem::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', 'other') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">Not in a building</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Where exactly <small>(optional)</small></span>
                    <input type="text" name="found_where" maxlength="120" value="{{ old('found_where') }}" placeholder="e.g. Canteen, table by the window">
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Found</span>
                    <input type="datetime-local" name="found_at" required value="{{ old('found_at', now()->format('Y-m-d\TH:i')) }}" @error('found_at') aria-invalid="true" @enderror>
                    @error('found_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Kept in <small>(optional)</small></span>
                    <input type="text" name="kept_in" maxlength="80" value="{{ old('kept_in', 'Gatehouse cabinet') }}">
                </label>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ route('lost-property.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Log it</button>
        </div>
    </form>
@endsection
