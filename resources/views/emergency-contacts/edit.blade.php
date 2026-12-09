@extends('layouts.app')

@section('title', 'Emergency contacts')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Emergency contacts</h2>
            <p class="page-sub">Who we should call if something happens to you at work. Only you and the people who manage staff can see these.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('emergency-contacts.update') }}" class="card emergency-form">
        @csrf
        @method('PUT')
        @foreach (range(1, \App\Models\EmergencyContact::MAX) as $position)
            @php $contact = $contacts->get($position); @endphp
            <fieldset class="plain-fieldset">
                <legend>{{ $position === 1 ? 'First contact' : 'Second contact (optional)' }}</legend>
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="contacts[{{ $position }}][name]" maxlength="80" value="{{ old("contacts.{$position}.name", $contact?->name) }}" @if ($position === 1) required @endif @error("contacts.{$position}.name") aria-invalid="true" @enderror>
                        @error("contacts.{$position}.name") <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Who they are to you</span>
                        <input type="text" name="contacts[{{ $position }}][relationship]" maxlength="40" value="{{ old("contacts.{$position}.relationship", $contact?->relationship) }}" placeholder="e.g. Partner, Mum" @error("contacts.{$position}.relationship") aria-invalid="true" @enderror>
                        @error("contacts.{$position}.relationship") <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Phone</span>
                        <input type="tel" name="contacts[{{ $position }}][phone]" maxlength="30" value="{{ old("contacts.{$position}.phone", $contact?->phone) }}" @if ($position === 1) required @endif @error("contacts.{$position}.phone") aria-invalid="true" @enderror>
                        @error("contacts.{$position}.phone") <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Other phone <small class="muted">(optional)</small></span>
                        <input type="tel" name="contacts[{{ $position }}][alt_phone]" maxlength="30" value="{{ old("contacts.{$position}.alt_phone", $contact?->alt_phone) }}" @error("contacts.{$position}.alt_phone") aria-invalid="true" @enderror>
                        @error("contacts.{$position}.alt_phone") <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
            </fieldset>
        @endforeach
        <button type="submit" class="btn btn-primary">Save</button>
    </form>
@endsection
