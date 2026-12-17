<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Your visitor pass · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f7f8fa" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0e13" media="(prefers-color-scheme: dark)">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page">
<main class="card login-card visitor-pass">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Visitor pass</h1>
    </div>

    <div>
        <h2 class="sub-title">{{ $visitor->name }}</h2>
        @if ($visitor->company)
            <p class="muted">{{ $visitor->company }}</p>
        @endif
        <dl class="visitor-pass-facts">
            <dt>Visiting</dt><dd>{{ $visitor->host?->name ?? 'Reception' }}</dd>
            @if ($visitor->expected_at)
                <dt>When</dt><dd>{{ $visitor->expected_at->format('l j F Y, H:i') }}</dd>
            @endif
        </dl>

        @if ($qr)
            <div class="visitor-pass-qr" role="img" aria-label="QR code for pass {{ $visitor->pass_code }}">{!! $qr !!}</div>
            <p class="visitor-pass-code">{{ substr($visitor->pass_code, 0, 5) }}-{{ substr($visitor->pass_code, 5) }}</p>
            <p class="muted small">
                @if ($visitor->isOnSite())
                    You’re signed in. Welcome!
                @else
                    When you arrive, scan this on the reception tablet or show it at the desk.
                @endif
            </p>
            @if ($agreement && ! $visitor->agreed_at)
                <details class="visitor-pass-rules">
                    <summary>{{ $agreement['title'] }}: you’ll agree to these when you sign in</summary>
                    <div class="kiosk-rules-text">{{ $agreement['text'] }}</div>
                </details>
            @endif
        @else
            <p class="notice">This visit is over. Thanks for coming.</p>
        @endif
    </div>
</main>
</body>
</html>
