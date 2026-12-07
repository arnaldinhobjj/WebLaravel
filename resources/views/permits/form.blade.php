@extends('layouts.app')

@section('title', 'Ask for a permit')

@section('content')
    <a href="{{ route('permits.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Permits to work</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Ask for a permit to work</h2>
            <p class="page-sub">Someone else approves it. The work may only start once it is approved, and only within its times.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('permits.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Kind of work</span>
                    <select name="type" required>
                        @foreach (\App\Models\WorkPermit::TYPES as $key => $definition)
                            <option value="{{ $key }}" @selected(old('type', $type) === $key)>{{ $definition['label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Done by</span>
                    <input type="text" name="done_by" maxlength="120" required value="{{ old('done_by') }}" placeholder="Person or contractor doing the work" @error('done_by') aria-invalid="true" @enderror>
                    @error('done_by') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>What work</span>
                <input type="text" name="title" maxlength="160" required value="{{ old('title') }}" placeholder="e.g. Weld new bracket on the conveyor frame" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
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
                    <span>Exactly where</span>
                    <input type="text" name="location" maxlength="120" required value="{{ old('location') }}" placeholder="e.g. Bay 2, conveyor 3" @error('location') aria-invalid="true" @enderror>
                    @error('location') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>From</span>
                    <input type="datetime-local" name="starts_at" required value="{{ old('starts_at', now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i')) }}" @error('starts_at') aria-invalid="true" @enderror>
                    @error('starts_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Until</span>
                    <input type="datetime-local" name="ends_at" required value="{{ old('ends_at', now()->addDay()->setTime(16, 0)->format('Y-m-d\TH:i')) }}" @error('ends_at') aria-invalid="true" @enderror>
                    @error('ends_at') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>

            <fieldset class="field permit-checks">
                <legend>Precautions in place</legend>
                @foreach (\App\Models\WorkPermit::TYPES as $key => $definition)
                    <div data-show-for="type:{{ $key }}">
                        @foreach ($definition['checks'] as $check)
                            <label class="check"><input type="checkbox" name="checks[]" value="{{ $check }}" @checked(in_array($check, old('checks', []), true))> {{ $check }}</label>
                        @endforeach
                    </div>
                @endforeach
                @error('checks') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            <label class="field">
                <span>Anything else <small>(optional)</small></span>
                <textarea name="extra_precautions" rows="3" maxlength="2000" placeholder="Other hazards and how they are controlled">{{ old('extra_precautions') }}</textarea>
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ route('permits.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Ask for approval</button>
        </div>
    </form>
@endsection
