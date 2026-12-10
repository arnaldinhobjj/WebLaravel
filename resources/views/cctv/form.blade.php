@extends('layouts.app')

@section('title', 'Ask for CCTV footage')

@section('content')
    <a href="{{ route('cctv.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> CCTV requests</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Ask for CCTV footage</h2>
            <p class="page-sub">Footage from before {{ $oldest->format('j M H:i') }} has already been overwritten. Ask for no more than {{ \App\Models\CctvRequest::MAX_SPAN_HOURS }} hours at a time.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('cctv.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Why</span>
                    <select name="reason" required>
                        @foreach (\App\Models\CctvRequest::REASONS as $key => $label)
                            <option value="{{ $key }}" @selected(old('reason') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Who is asking <small class="muted">(police, the person filmed, insurer)</small></span>
                    <input type="text" name="requester_name" maxlength="120" value="{{ old('requester_name') }}" @error('requester_name') aria-invalid="true" @enderror>
                    @error('requester_name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Cameras or area</span>
                <input type="text" name="cameras" maxlength="200" required value="{{ old('cameras') }}" placeholder="e.g. Car park cameras 3 and 4" @error('cameras') aria-invalid="true" @enderror>
                @error('cameras') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>From</span>
                    <input type="datetime-local" name="footage_from" required value="{{ old('footage_from') }}" @error('footage_from') aria-invalid="true" @enderror>
                    @error('footage_from') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>To</span>
                    <input type="datetime-local" name="footage_to" required value="{{ old('footage_to') }}" @error('footage_to') aria-invalid="true" @enderror>
                    @error('footage_to') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>What happened and what you need to see</span>
                <textarea name="details" rows="5" maxlength="1000" required>{{ old('details') }}</textarea>
                @error('details') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">Send request</button>
        </div>
    </form>
@endsection
