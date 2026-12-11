@extends('layouts.app')

@section('title', 'Ask for a courier')

@section('content')
    <a href="{{ route('couriers.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Couriers</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Ask for a courier</h2>
            <p class="page-sub">Leave the parcel in the mailroom, labelled with the number you get next.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('couriers.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <h3 class="sub-title">Where to</h3>
            <label class="field">
                <span>Recipient</span>
                <input type="text" name="recipient" maxlength="120" required value="{{ old('recipient') }}" placeholder="Person or company" @error('recipient') aria-invalid="true" @enderror>
                @error('recipient') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Address</span>
                <textarea name="address" rows="3" maxlength="500" required @error('address') aria-invalid="true" @enderror>{{ old('address') }}</textarea>
                @error('address') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Postcode</span>
                    <input type="text" name="postcode" maxlength="12" required value="{{ old('postcode') }}" @error('postcode') aria-invalid="true" @enderror>
                    @error('postcode') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Phone <small class="muted">(optional)</small></span>
                    <input type="tel" name="phone" maxlength="30" value="{{ old('phone') }}">
                </label>
            </div>
        </div>

        <div class="card">
            <h3 class="sub-title">What and when</h3>
            <label class="field">
                <span>What’s in it</span>
                <input type="text" name="contents" maxlength="200" required value="{{ old('contents') }}" placeholder="e.g. Signed contracts, sample parts" @error('contents') aria-invalid="true" @enderror>
                @error('contents') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Parcels</span>
                    <input type="number" name="parcels" min="1" max="99" required value="{{ old('parcels', 1) }}" @error('parcels') aria-invalid="true" @enderror>
                    @error('parcels') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Total weight, kg <small class="muted">(optional)</small></span>
                    <input type="number" name="weight_kg" min="0.01" max="1000" step="0.01" value="{{ old('weight_kg') }}" @error('weight_kg') aria-invalid="true" @enderror>
                    @error('weight_kg') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Service</span>
                    <select name="service" required @error('service') aria-invalid="true" @enderror>
                        @foreach (\App\Models\CourierBooking::SERVICES as $key => $label)
                            <option value="{{ $key }}" @selected(old('service', 'next_day') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('service') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Needed there by <small class="muted">(optional)</small></span>
                    <input type="date" name="needed_by" min="{{ today()->toDateString() }}" value="{{ old('needed_by') }}" @error('needed_by') aria-invalid="true" @enderror>
                    @error('needed_by') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <button type="submit" class="btn btn-primary">Ask the mailroom</button>
        </div>
    </form>
@endsection
