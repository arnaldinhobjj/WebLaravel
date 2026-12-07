@extends('layouts.app')

@section('title', 'Check '.$vehicle->registration)

@section('content')
    <a href="{{ route('fleet.show', $vehicle) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $vehicle->registration }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Walkaround check: <span class="registration">{{ $vehicle->registration }}</span></h2>
            <p class="page-sub">Walk around {{ $vehicle->make_model }} before you drive it. Mark anything wrong as a defect and describe it; the fleet managers are told straight away.</p>
        </div>
    </div>

    @php $items = old('items', []); @endphp
    <form method="POST" action="{{ route('fleet.checks.store', $vehicle) }}" class="narrow-form">
        @csrf
        <div class="card">
            @error('items') <p class="field-error">{{ $message }}</p> @enderror
            <ul class="check-items">
                @foreach (\App\Models\VehicleCheck::ITEMS as $key => $label)
                    <li>
                        <span>{{ $label }}</span>
                        <span class="segmented" role="radiogroup" aria-label="{{ $label }}">
                            <label class="segment segment-pass"><input type="radio" name="items[{{ $key }}]" value="ok" @checked(($items[$key] ?? null) === 'ok')><span>OK</span></label>
                            <label class="segment segment-fail"><input type="radio" name="items[{{ $key }}]" value="defect" @checked(($items[$key] ?? null) === 'defect')><span>Defect</span></label>
                        </span>
                    </li>
                @endforeach
            </ul>
            <label class="field">
                <span>Defects <small>(needed if anything is marked as a defect)</small></span>
                <textarea name="note" rows="3" maxlength="500" placeholder="e.g. Nearside brake light not working" @error('note') aria-invalid="true" @enderror>{{ old('note') }}</textarea>
                @error('note') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <fieldset class="check-list">
                <legend>Safe to drive?</legend>
                <label class="check"><input type="radio" name="safe_to_drive" value="1" @checked(old('safe_to_drive', '1') === '1')> Yes</label>
                <label class="check"><input type="radio" name="safe_to_drive" value="0" @checked(old('safe_to_drive') === '0')> No: take it off the road</label>
                @error('safe_to_drive') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
        </div>
        <div class="form-actions">
            <a href="{{ route('fleet.show', $vehicle) }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Save check</button>
        </div>
    </form>
@endsection
