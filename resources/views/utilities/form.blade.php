@extends('layouts.app')

@section('title', $meter->exists ? 'Edit '.$meter->name : 'New meter')

@section('content')
    <a href="{{ $meter->exists ? route('utilities.show', $meter) : route('utilities.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $meter->exists ? $meter->name : 'Utilities' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $meter->exists ? 'Edit meter' : 'New meter' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $meter->exists ? route('utilities.update', $meter) : route('utilities.store') }}" class="narrow-form">
        @csrf
        @if ($meter->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $meter->name) }}" placeholder="e.g. Building C main supply" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None</option>
                        @foreach ($buildings as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('building_id', $meter->building_id) === (string) $choice->id)>{{ $choice->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Utility</span>
                    <select name="utility" required>
                        @foreach (\App\Models\Meter::UTILITIES as $value => $utility)
                            <option value="{{ $value }}" @selected(old('utility', $meter->utility) === $value)>{{ $utility['label'] }}</option>
                        @endforeach
                    </select>
                    @error('utility') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Unit</span>
                    <input type="text" name="unit" maxlength="20" required value="{{ old('unit', $meter->unit) }}" list="meter-units" @error('unit') aria-invalid="true" @enderror>
                    <datalist id="meter-units"><option value="kWh"><option value="MWh"><option value="m³"><option value="litres"></datalist>
                    @error('unit') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Read every (days)</span>
                    <input type="number" name="read_every_days" min="1" max="366" required value="{{ old('read_every_days', $meter->read_every_days) }}" @error('read_every_days') aria-invalid="true" @enderror>
                    @error('read_every_days') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Serial number <small>(optional)</small></span>
                <input type="text" name="serial" maxlength="60" value="{{ old('serial', $meter->serial) }}">
                @error('serial') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $meter->exists ? route('utilities.show', $meter) : route('utilities.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $meter->exists ? 'Save' : 'Add meter' }}</button>
        </div>
    </form>
@endsection
