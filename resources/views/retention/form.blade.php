@extends('layouts.app')

@section('title', $rule->exists ? 'Edit '.$rule->record : 'Add a record type')

@section('content')
    <a href="{{ $rule->exists ? route('retention.show', $rule) : route('retention.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $rule->exists ? $rule->record : 'Records retention' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $rule->exists ? 'Edit '.$rule->record : 'Add a record type' }}</h2>
            @if ($rule->exists) <p class="page-sub">Saving counts as this year’s review.</p> @endif
        </div>
    </div>

    @php($years = $rule->keep_months % 12 === 0)
    <form method="POST" action="{{ $rule->exists ? route('retention.update', $rule) : route('retention.store') }}" class="narrow-form">
        @csrf
        @if ($rule->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Records</span>
                    <input type="text" name="record" required maxlength="150" placeholder="e.g. Payroll records" value="{{ old('record', $rule->record) }}" @error('record') aria-invalid="true" @enderror>
                    @error('record') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Area</span>
                    <select name="category" required>
                        @foreach (\App\Models\RetentionRule::CATEGORIES as $key => $label)
                            <option value="{{ $key }}" @selected(old('category', $rule->category) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Keep for</span>
                    <input type="number" name="keep_for" required min="1" max="1200" value="{{ old('keep_for', $years ? intdiv($rule->keep_months, 12) : $rule->keep_months) }}" @error('keep_for') aria-invalid="true" @enderror>
                    @error('keep_for') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Unit</span>
                    <select name="keep_unit" required>
                        <option value="years" @selected(old('keep_unit', $years ? 'years' : 'months') === 'years')>Years</option>
                        <option value="months" @selected(old('keep_unit', $years ? 'years' : 'months') === 'months')>Months</option>
                    </select>
                </label>
            </div>
            <label class="field">
                <span>From</span>
                <input type="text" name="from_event" required maxlength="150" placeholder="e.g. the end of the tax year, the person leaving" value="{{ old('from_event', $rule->from_event) }}" @error('from_event') aria-invalid="true" @enderror>
                @error('from_event') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Why that long <small class="muted">(law or reason, optional)</small></span>
                <textarea name="reason" rows="2" maxlength="500" @error('reason') aria-invalid="true" @enderror>{{ old('reason', $rule->reason) }}</textarea>
                @error('reason') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Then</span>
                    <select name="disposal" required>
                        @foreach (\App\Models\RetentionRule::DISPOSALS as $key => $label)
                            <option value="{{ $key }}" @selected(old('disposal', $rule->disposal) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Dispose of every … months <small class="muted">(optional)</small></span>
                    <input type="number" name="dispose_every_months" min="1" max="120" value="{{ old('dispose_every_months', $rule->dispose_every_months) }}" @error('dispose_every_months') aria-invalid="true" @enderror>
                    @error('dispose_every_months') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Owner</span>
                <select name="owner_id">
                    <option value="">—</option>
                    @foreach ($people as $person)
                        <option value="{{ $person->id }}" @selected((string) old('owner_id', $rule->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">{{ $rule->exists ? 'Save' : 'Add it' }}</button>
        </div>
    </form>
@endsection
