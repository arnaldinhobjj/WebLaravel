<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Welcome · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page">
<main class="card login-card">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Fort Vale</h1>
    </div>

    <form method="POST" action="{{ route('invite.update') }}" class="login-form">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <p>Welcome. Choose a password to finish setting up your account.</p>
        <label class="field">
            <span>Email</span>
            <input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="username" required @error('email') aria-invalid="true" @enderror>
            @error('email') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" required minlength="8" autocomplete="new-password" autofocus @error('password') aria-invalid="true" @enderror>
            @error('password') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <label class="field">
            <span>Password again</span>
            <input type="password" name="password_confirmation" required autocomplete="new-password">
        </label>
        <button type="submit" class="btn btn-primary">Save and sign in</button>
    </form>
</main>
</body>
</html>
