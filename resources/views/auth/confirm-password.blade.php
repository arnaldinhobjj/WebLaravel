@extends('layouts.app')

@section('title', 'Confirm your password')

@section('content')
    <form method="POST" action="{{ route('password.confirm') }}" class="card narrow-form">
        @csrf
        <h2 class="section-title">Confirm your password</h2>
        <p class="muted">For your security, enter your password before carrying on. We won’t ask again for a few hours.</p>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" required autofocus autocomplete="current-password" @error('password') aria-invalid="true" @enderror>
            @error('password') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Confirm</button>
        </div>
    </form>
@endsection
