@extends('layouts.app')

@section('title', $substance->exists ? 'Edit '.$substance->name : 'Add a substance')

@section('content')
    <a href="{{ $substance->exists ? route('substances.show', $substance) : route('substances.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $substance->exists ? $substance->name : 'Hazardous substances' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $substance->exists ? 'Edit '.$substance->name : 'Add a substance' }}</h2>
        </div>
    </div>

    @php $ticked = old('hazards', $substance->hazards ?? []); @endphp
    <form method="POST" action="{{ $substance->exists ? route('substances.update', $substance) : route('substances.store') }}" class="narrow-form">
        @csrf
        @if ($substance->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $substance->name) }}" placeholder="e.g. Heavy-duty degreaser" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Supplier <small>(optional)</small></span>
                    <input type="text" name="supplier" maxlength="120" value="{{ old('supplier', $substance->supplier) }}">
                </label>
            </div>
            <fieldset class="check-list">
                <legend>Hazards</legend>
                <div class="people-picks">
                    @foreach (\App\Models\Substance::HAZARDS as $value => $label)
                        <label class="check"><input type="checkbox" name="hazards[]" value="{{ $value }}" @checked(in_array($value, $ticked, true))> <span>{{ $label }}</span></label>
                    @endforeach
                </div>
                @error('hazards') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Stored</span>
                    <input type="text" name="stored_at" maxlength="120" required value="{{ old('stored_at', $substance->stored_at) }}" placeholder="e.g. Chemical store, Warehouse B" @error('stored_at') aria-invalid="true" @enderror>
                    @error('stored_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>How much <small>(optional)</small></span>
                    <input type="text" name="quantity" maxlength="60" value="{{ old('quantity', $substance->quantity) }}" placeholder="e.g. 4 × 5 L">
                </label>
            </div>
            <label class="field">
                <span>Used for <small>(optional)</small></span>
                <input type="text" name="used_for" maxlength="200" value="{{ old('used_for', $substance->used_for) }}" placeholder="e.g. Cleaning engine parts in the workshop">
            </label>
            <label class="field">
                <span>Controls and PPE <small>(optional)</small></span>
                <textarea name="controls" rows="3" maxlength="2000" placeholder="e.g. Use in a ventilated area. Nitrile gloves and goggles.">{{ old('controls', $substance->controls) }}</textarea>
            </label>
            <label class="field">
                <span>First aid <small>(optional)</small></span>
                <textarea name="first_aid" rows="3" maxlength="2000" placeholder="e.g. Eyes: rinse with water for 15 minutes.">{{ old('first_aid', $substance->first_aid) }}</textarea>
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Responsible <small>(optional)</small></span>
                    <select name="owner_id">
                        <option value="">No one</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $substance->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Last reviewed <small>(optional)</small></span>
                    <input type="date" name="reviewed_on" max="{{ today()->toDateString() }}" value="{{ old('reviewed_on', $substance->reviewed_on?->toDateString()) }}" @error('reviewed_on') aria-invalid="true" @enderror>
                    @error('reviewed_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ $substance->exists ? route('substances.show', $substance) : route('substances.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $substance->exists ? 'Save' : 'Add substance' }}</button>
        </div>
    </form>
@endsection
