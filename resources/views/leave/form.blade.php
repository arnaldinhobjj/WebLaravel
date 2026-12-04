@extends('layouts.app')

@section('title', 'Ask for leave')

@section('content')
    <a href="{{ route('leave.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Leave</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Ask for leave</h2>
            <p class="page-sub">Weekends don’t count. You have used {{ $annualTaken }} of {{ \App\Models\LeaveRequest::ANNUAL_ALLOWANCE }} days of annual leave in {{ today()->year }}.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('leave.store') }}" class="narrow-form">
        @csrf
        <div class="card">
            <label class="field">
                <span>Type</span>
                <select name="type" required>
                    @foreach (\App\Models\LeaveRequest::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(old('type', 'annual') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>First day</span>
                    <input type="date" name="starts_on" required value="{{ old('starts_on') }}" @error('starts_on') aria-invalid="true" @enderror>
                    @error('starts_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Last day</span>
                    <input type="date" name="ends_on" required value="{{ old('ends_on') }}" @error('ends_on') aria-invalid="true" @enderror>
                    @error('ends_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Note <small>(optional)</small></span>
                <input type="text" name="reason" maxlength="200" value="{{ old('reason') }}" placeholder="e.g. Family wedding">
                @error('reason') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ route('leave.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">Ask</button>
        </div>
    </form>
@endsection
