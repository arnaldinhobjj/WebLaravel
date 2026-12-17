<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Fort Vale</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f7f8fa" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0e13" media="(prefers-color-scheme: dark)">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/icon-180.png">
    <script src="{{ asset('js/passkeys.js') }}?v={{ filemtime(public_path('js/passkeys.js')) }}" defer></script>
    <script src="{{ asset('js/fortvale.js') }}?v={{ filemtime(public_path('js/fortvale.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page">
<main class="card login-card">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Fort Vale</h1>
    </div>

    <form method="POST" action="{{ route('login') }}" class="login-form">
        @csrf
        @if (session('status')) <p class="notice" role="status">{{ session('status') }}</p> @endif
        <label class="field">
            <span>Email</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus @error('email') aria-invalid="true" @enderror>
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
        <button type="submit" class="btn btn-primary" data-magnetic>Sign in</button>
        <p class="muted small"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
    </form>

    <div class="login-providers">
        <p class="muted small">Or</p>
        <button type="button" class="btn" data-passkey-login data-options-url="{{ route('passkey.login-options') }}" data-login-url="{{ route('passkey.login') }}">Sign in with a passkey</button>
        <p class="field-error" data-passkey-error aria-live="polite"></p>
        @foreach ($providers as $provider => $label)
            <a href="{{ route('login.social', $provider) }}" class="btn">Sign in with {{ $label }}</a>
        @endforeach
    </div>
</main>
</body>
</html>
