<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Welcome · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f7f8fa" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0e13" media="(prefers-color-scheme: dark)">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page kiosk-page">
<main class="kiosk">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Welcome to Fort Vale</h1>
    </div>

    @if (session('status'))
        <p class="notice kiosk-message" role="status">{{ session('status') }}</p>
    @endif

    @if ($agreement)
        <section class="card kiosk-rules" aria-labelledby="kiosk-rules-title">
            <h2 class="sub-title" id="kiosk-rules-title">{{ $agreement['title'] }}</h2>
            <div class="kiosk-rules-text" tabindex="0">{{ $agreement['text'] }}</div>
        </section>
    @endif

    <form method="POST" action="{{ route('kiosk.pass', $token) }}" class="card login-form" data-scan="submit">
        @csrf
        <h2 class="sub-title">Have a pass?</h2>
        <div class="kiosk-pass">
            <label class="field">
                <span>Scan the QR code from your email, or type the code</span>
                <input type="text" name="code" maxlength="40" autocomplete="off" value="{{ old('code') }}" autocapitalize="characters" data-scan-field @error('code', 'pass') aria-invalid="true" @enderror>
            </label>
            <button type="button" class="btn" data-scan-camera>Scan with camera</button>
            <button type="submit" class="btn btn-primary">Sign in with pass</button>
        </div>
        @error('code', 'pass') <p class="field-error">{{ $message }}</p> @enderror
        @if ($agreement)
            <label class="check kiosk-agree"><input type="checkbox" name="agree" value="1" required> I’ve read and agree to the {{ $agreement['title'] }} above</label>
            @error('agree', 'pass') <p class="field-error">{{ $message }}</p> @enderror
        @endif
        <video hidden playsinline muted></video>
        <p class="scan-message" data-scan-message aria-live="polite"></p>
    </form>

    <div class="kiosk-panels">
        <form method="POST" action="{{ route('kiosk.sign-in', $token) }}" class="card login-form">
            @csrf
            <h2 class="sub-title">Signing in</h2>
            <label class="field">
                <span>Your name</span>
                <input type="text" name="name" maxlength="120" required autocomplete="off" value="{{ old('name') }}" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Company <small>(optional)</small></span>
                <input type="text" name="company" maxlength="120" autocomplete="off" value="{{ old('company') }}">
            </label>
            <label class="field">
                <span>Who are you visiting?</span>
                <input type="text" name="host" maxlength="120" required autocomplete="off" list="kiosk-hosts" value="{{ old('host') }}" @error('host') aria-invalid="true" @enderror>
                <datalist id="kiosk-hosts">
                    @foreach ($hosts as $hostName)
                        <option value="{{ $hostName }}">
                    @endforeach
                </datalist>
                @error('host') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @if ($agreement)
                <label class="check kiosk-agree"><input type="checkbox" name="agree" value="1" required @checked(old('agree'))> I’ve read and agree to the {{ $agreement['title'] }} above</label>
                @error('agree') <p class="field-error">{{ $message }}</p> @enderror
            @endif
            <button type="submit" class="btn btn-primary">Sign in</button>
        </form>

        <form method="POST" action="{{ route('kiosk.sign-out', $token) }}" class="card login-form">
            @csrf
            <h2 class="sub-title">Leaving</h2>
            <label class="field">
                <span>Your name</span>
                <input type="text" name="name" maxlength="120" required autocomplete="off" @error('leaving_name', 'leaving') aria-invalid="true" @enderror>
                @error('leaving_name', 'leaving') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn">Sign out</button>
        </form>
    </div>
</main>
<script src="{{ asset('js/barcode-scan.js') }}?v={{ filemtime(public_path('js/barcode-scan.js')) }}" defer></script>
</body>
</html>
