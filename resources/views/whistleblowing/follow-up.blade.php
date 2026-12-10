@extends('layouts.app')

@section('title', 'Follow up an anonymous report')

@section('content')
    <a href="{{ route('whistleblowing.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Whistleblowing</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Follow up an anonymous report</h2>
            <p class="page-sub">Enter the reference and code you were given when you raised it to read replies and add more.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('whistleblowing.follow-up.open') }}" class="narrow-form">
        @csrf
        <div class="card">
            <label class="field">
                <span>Reference</span>
                <input type="text" name="reference" required maxlength="20" autocomplete="off" placeholder="WB-…" value="{{ old('reference') }}" @error('reference') aria-invalid="true" @enderror>
                @error('reference') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Code</span>
                <input type="password" name="code" required maxlength="40" autocomplete="off" @error('code') aria-invalid="true" @enderror>
                @error('code') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Open it</button>
        </div>
    </form>
@endsection
