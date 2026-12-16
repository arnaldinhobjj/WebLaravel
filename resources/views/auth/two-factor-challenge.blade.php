<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two-step sign-in · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page">
<main class="card login-card">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Fort Vale</h1>
    </div>

    <form method="POST" action="{{ route('two-factor.challenge') }}" class="login-form">
        @csrf
        <p>Enter the 6-digit code from your authenticator app.</p>
        <label class="field">
            <span>Code</span>
            <input type="text" name="code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" autofocus @error('code') aria-invalid="true" @enderror>
            @error('code') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <details @if ($errors->has('recovery_code')) open @endif>
            <summary>Lost your phone? Use a recovery code</summary>
            <label class="field">
                <span>Recovery code</span>
                <input type="text" name="recovery_code" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="40" @error('recovery_code') aria-invalid="true" @enderror>
                @error('recovery_code') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </details>
        <button type="submit" class="btn btn-primary">Sign in</button>
        <p class="muted small"><a href="{{ route('login') }}">Start again</a></p>
    </form>
</main>
</body>
</html>
