@extends('layouts.app')

@section('title', $activation->exists ? 'Edit alarm activation' : 'Record an alarm activation')

@section('content')
    <a href="{{ route('alarms.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Alarm activations</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $activation->exists ? 'Edit alarm activation' : 'Record an alarm activation' }}</h2>
            @unless ($activation->exists)
                <p class="page-sub">Record it now even if you don’t know why it went off yet; you can fill in the rest later.</p>
            @endunless
        </div>
    </div>

    <form method="POST" action="{{ $activation->exists ? route('alarms.update', $activation) : route('alarms.store') }}" class="narrow-form">
        @csrf
        @if ($activation->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Building</span>
                    <select name="building_id" required @error('building_id') aria-invalid="true" @enderror>
                        <option value="">Choose…</option>
                        @foreach ($buildings as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('building_id', $activation->building_id) === (string) $choice->id)>{{ $choice->name }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Zone <small class="muted">(optional)</small></span>
                    <input type="text" name="zone" maxlength="80" value="{{ old('zone', $activation->zone) }}" placeholder="e.g. Zone 4, goods in">
                    @error('zone') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Went off</span>
                    <input type="datetime-local" name="activated_at" required value="{{ old('activated_at', $activation->activated_at?->format('Y-m-d\TH:i')) }}" @error('activated_at') aria-invalid="true" @enderror>
                    @error('activated_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Cause</span>
                    <select name="cause" required>
                        @foreach (\App\Models\AlarmActivation::CAUSES as $key => $label)
                            <option value="{{ $key }}" @selected(old('cause', $activation->cause) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('cause') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Attended by <small class="muted">(optional)</small></span>
                    <select name="attended_by_id">
                        <option value="">Nobody yet</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('attended_by_id', $activation->attended_by_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('attended_by_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Arrived <small class="muted">(optional)</small></span>
                    <input type="datetime-local" name="attended_at" value="{{ old('attended_at', $activation->attended_at?->format('Y-m-d\TH:i')) }}" @error('attended_at') aria-invalid="true" @enderror>
                    @error('attended_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Reset <small class="muted">(optional)</small></span>
                    <input type="datetime-local" name="reset_at" value="{{ old('reset_at', $activation->reset_at?->format('Y-m-d\TH:i')) }}" @error('reset_at') aria-invalid="true" @enderror>
                    @error('reset_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Police reference <small class="muted">(if called)</small></span>
                    <input type="text" name="police_reference" maxlength="40" value="{{ old('police_reference', $activation->police_reference) }}">
                    @error('police_reference') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="check"><input type="hidden" name="police_called" value="0"><input type="checkbox" name="police_called" value="1" @checked(old('police_called', $activation->police_called))> The police were called</label>
            <label class="field">
                <span>What happened <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="4" maxlength="1000">{{ old('notes', $activation->notes) }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">{{ $activation->exists ? 'Save' : 'Record activation' }}</button>
        </div>
    </form>
@endsection
