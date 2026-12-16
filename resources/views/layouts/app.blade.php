<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if (in_array($currentUser->theme, ['light', 'dark'], true)) data-theme="{{ $currentUser->theme }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="fv-user" content="{{ $currentUser->id }}">
    <title>@yield('title', 'Home') · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#2456d6">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/icon-180.png">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232456d6' stroke-width='2' stroke-linejoin='round'%3E%3Cpath d='M4 21V8l2-1V4h2.5v2h2V4h3v2h2V4H18v3l2 1v13h-5.5v-4.5a2.5 2.5 0 0 0-5 0V21z'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
    <script>
        try {
            if (localStorage.getItem('fv.sidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed');
        } catch (e) {}
    </script>
    @stack('head')
</head>
<body @can('tickets.create') data-new-ticket-url="{{ route('tickets.create') }}" @endcan>
<a href="#content" class="skip-link">{{ __('Skip to main content') }}</a>
<div class="window">
    @include('partials.sidebar')

    <div class="main">
        @include('partials.titlebar')

        <main class="content" id="content" tabindex="-1">
            @yield('content')
        </main>
    </div>
</div>

@if (session('status'))
    <div class="toast" role="status" data-toast>{{ session('status') }}</div>
@endif

@can('ai.chat')
    @include('partials.ai-tasks')
@endcan

{{-- Ctrl/Cmd+K: jump to any page or record. --}}
<dialog class="quick-switcher" data-quick-switcher data-find-url="{{ route('find') }}" aria-label="{{ __('Go to a page or record') }}">
    <form method="GET" action="{{ route('find') }}" class="quick-switcher-form">
        <x-icon name="search" :size="18" />
        <input type="search" name="q" placeholder="{{ __('Go to a page, person, ticket…') }}" autocomplete="off" aria-controls="quick-switcher-results" aria-autocomplete="list" data-quick-switcher-input>
        <kbd>Esc</kbd>
    </form>
    <div class="quick-switcher-results" id="quick-switcher-results" role="listbox" aria-label="{{ __('Matches') }}">
        <p class="muted small quick-switcher-hint">{{ __('Type at least two letters. Use the arrow keys and Enter to open.') }}</p>
    </div>
</dialog>

<script src="{{ asset('js/photo-markup.js') }}?v={{ filemtime(public_path('js/photo-markup.js')) }}" defer></script>
<script src="{{ asset('js/fortvale.js') }}?v={{ filemtime(public_path('js/fortvale.js')) }}" defer></script>
<script src="{{ asset('js/offline-forms.js') }}?v={{ filemtime(public_path('js/offline-forms.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
