@extends('layouts.app')

@section('title', $permit->exists ? 'Permit '.$permit->registration : 'Issue a parking permit')

@section('content')
    <a href="{{ route('parking.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Parking</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $permit->exists ? 'Permit for '.$permit->registration : 'Issue a parking permit' }}</h2>
            @if ($permit->exists)
                <p class="page-sub">@include('parking._state')</p>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $permit->exists ? route('parking.update', $permit) : route('parking.store') }}" class="narrow-form">
        @csrf
        @if ($permit->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Registration</span>
                    <input type="text" name="registration" maxlength="14" required value="{{ old('registration', $permit->registration) }}" placeholder="e.g. AB12 CDE" autocapitalize="characters" @error('registration') aria-invalid="true" @enderror>
                    @error('registration') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Vehicle <small>(optional)</small></span>
                    <input type="text" name="vehicle" maxlength="60" value="{{ old('vehicle', $permit->vehicle) }}" placeholder="e.g. Blue Ford Transit">
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>For</span>
                    <select name="user_id">
                        <option value="">A visitor or contractor</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('user_id', $permit->user_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field" data-show-for="user_id:">
                    <span>Their name and company</span>
                    <input type="text" name="holder_name" maxlength="120" value="{{ old('holder_name', $permit->holder_name) }}" placeholder="e.g. Jo Banks, Apex Lifts">
                </label>
            </div>
            <label class="field">
                <span>Car park</span>
                <select name="car_park" required>
                    @foreach (\App\Models\ParkingPermit::CAR_PARKS as $value => $label)
                        <option value="{{ $value }}" @selected(old('car_park', $permit->car_park) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Valid from</span>
                    <input type="date" name="valid_from" required value="{{ old('valid_from', $permit->valid_from?->toDateString()) }}">
                    @error('valid_from') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Valid until</span>
                    <input type="date" name="valid_until" required value="{{ old('valid_until', $permit->valid_until?->toDateString()) }}" @error('valid_until') aria-invalid="true" @enderror>
                    @error('valid_until') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ route('parking.index') }}" class="btn">Cancel</a>
            @if (! $permit->exists || $permit->revoked_at === null)
                <button type="submit" class="btn btn-primary">{{ $permit->exists ? 'Save' : 'Issue permit' }}</button>
            @endif
        </div>
    </form>

    @if ($permit->exists && $permit->revoked_at === null)
        <form method="POST" action="{{ route('parking.revoke', $permit) }}" class="narrow-form card" data-confirm="Revoke the permit for {{ $permit->registration }}?">
            @csrf
            <h3 class="sub-title">Revoke it</h3>
            <label class="field">
                <span>Why</span>
                <input type="text" name="revoke_reason" maxlength="200" required value="{{ old('revoke_reason') }}" placeholder="e.g. Left Fort Vale, car sold" @error('revoke_reason') aria-invalid="true" @enderror>
                @error('revoke_reason') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-ghost-danger">Revoke permit</button>
        </form>
    @endif
@endsection
