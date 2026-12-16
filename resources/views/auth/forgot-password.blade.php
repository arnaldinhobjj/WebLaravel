<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot password · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page">
<main class="card login-card">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Fort Vale</h1>
    </div>

    <form method="POST" action="{{ route('password.email') }}" class="login-form">
        @csrf
        <p>Enter your work email and we’ll send you a link to choose a new password.</p>
        @if (session('status')) <p class="notice" role="status">{{ session('status') }}</p> @endif
        <label class="field">
            <span>Email</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus @error('email') aria-invalid="true" @enderror>
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <button type="submit" class="btn btn-primary">Send the link</button>
        <p class="muted small"><a href="{{ route('login') }}">Back to sign in</a></p>
    </form>
</main>
</body>
</html>
