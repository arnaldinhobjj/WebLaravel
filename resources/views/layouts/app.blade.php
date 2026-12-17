<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @if (in_array($currentUser->theme, ['light', 'dark'], true)) data-theme="{{ $currentUser->theme }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="fv-user" content="{{ $currentUser->id }}">
    <title>@yield('title', 'Home') · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    @if (in_array($currentUser->theme, ['light', 'dark'], true))
        <meta name="theme-color" content="{{ $currentUser->theme === 'dark' ? '#0b0e13' : '#f7f8fa' }}">
    @else
        <meta name="theme-color" content="#f7f8fa" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0b0e13" media="(prefers-color-scheme: dark)">
    @endif
    <link rel="preload" href="{{ asset('fonts/geist/Geist-Variable.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/icons/icon-180.png">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23c2410c' stroke-width='2' stroke-linejoin='round'%3E%3Cpath d='M4 21V8l2-1V4h2.5v2h2V4h3v2h2V4H18v3l2 1v13h-5.5v-4.5a2.5 2.5 0 0 0-5 0V21z'/%3E%3C/svg%3E">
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
        <input type="search" name="q" placeholder="{{ __('Go to a page, person, ticket…') }}" autocomplete="off" aria-controls="quick-switcher-results" aria-autocomplete="list" role="combobox" aria-expanded="true" data-quick-switcher-input>
        <kbd>Esc</kbd>
    </form>
    <div class="quick-switcher-results" id="quick-switcher-results" role="listbox" aria-label="{{ __('Matches') }}">
        <p class="muted small quick-switcher-hint">{{ __('Type at least two letters. Use the arrow keys and Enter to open.') }}</p>
    </div>
</dialog>

{{-- The ? button: help for the area this page belongs to. --}}
<dialog class="help-panel" data-help-panel aria-labelledby="help-panel-title">
    <header class="help-panel-head">
        <h2 id="help-panel-title" class="sub-title">{{ $helpArea ? __('Help: :area', ['area' => $helpArea['label']]) : __('Help') }}</h2>
        <button type="button" class="tool-btn" data-help-close title="{{ __('Close') }}"><x-icon name="x" :size="16" /><span class="sr-only">{{ __('Close') }}</span></button>
    </header>
    @if ($helpArticles->isNotEmpty())
        <ul class="help-articles">
            @foreach ($helpArticles as $article)
                <li><a href="{{ route('kb.show', $article) }}">{{ $article->title }}</a>@if ($article->summary) <small class="muted">{{ $article->summary }}</small>@endif</li>
            @endforeach
        </ul>
    @elseif ($helpArea)
        <p class="muted small">{{ __('No help articles for this page yet.') }}@can('knowledge_base.create') <a href="{{ route('kb.create') }}">{{ __('Write one') }}</a>@endcan</p>
    @endif
    <dl class="help-keys">
        <dt><kbd>Ctrl</kbd> <kbd>K</kbd></dt><dd>{{ __('Go to any page or record') }}</dd>
        <dt><kbd>[</kbd></dt><dd>{{ __('Show or hide sidebar') }}</dd>
    </dl>
    <div class="help-panel-actions">
        <button type="button" class="btn" data-tour-start>{{ __('Take the tour') }}</button>
        @can('knowledge_base.view')<a class="btn" href="{{ route('kb.index') }}">{{ __('Knowledge base') }}</a>@endcan
        @can('tickets.create')<a class="btn" href="{{ route('tickets.create', ['category' => 'general']) }}">{{ __('Ask for help') }}</a>@endcan
    </div>
</dialog>

{{-- First-run tour: one step per part of the page frame. --}}
<template data-tour-steps data-done-url="{{ route('tour.complete') }}" data-skip="{{ __('Skip') }}" data-back="{{ __('Back') }}" data-next="{{ __('Next') }}" data-done="{{ __('Done') }}" @if ($startTour) data-autostart @endif>
    <section data-target="menu"><h2>{{ __('Everything is in the menu') }}</h2><p>{{ __('Open a section to see its pages. You only see what your tags allow.') }}</p></section>
    <section data-target="search"><h2>{{ __('Search and jump') }}</h2><p>{{ __('Search finds pages, people, tickets and records. Press Ctrl K (⌘ K on a Mac) from anywhere to jump straight there.') }}</p></section>
    <section data-target="bell"><h2>{{ __('Reminders and mentions') }}</h2><p>{{ __('The bell gathers what needs you. Choose what each area sends you in Settings.') }}</p></section>
    <section data-target="account"><h2>{{ __('Your menu') }}</h2><p>{{ __('Your tickets, your actions and Settings, where you can change the theme and language.') }}</p></section>
    <section data-target="help"><h2>{{ __('Help on every page') }}</h2><p>{{ __('This button shows help for the page you are on. You can take this tour again from there.') }}</p></section>
</template>

<script src="{{ asset('js/photo-markup.js') }}?v={{ filemtime(public_path('js/photo-markup.js')) }}" defer></script>
<script src="{{ asset('js/fortvale.js') }}?v={{ filemtime(public_path('js/fortvale.js')) }}" defer></script>
<script src="{{ asset('js/offline-forms.js') }}?v={{ filemtime(public_path('js/offline-forms.js')) }}" defer></script>
@stack('scripts')
</body>
</html>
