<aside class="sidebar" id="sidebar" aria-label="{{ __('Main navigation') }}">
    <a class="brand" href="{{ route('dashboard') }}">
        <span class="brand-mark"><x-icon name="logo" :size="18" /></span>
        <span class="brand-name">Fort&nbsp;Vale</span>
    </a>

    <nav class="nav" data-tour="menu">
        @foreach ($navigation as $group)
            @include('partials.nav-group', ['group' => $group])
        @endforeach
    </nav>

    <nav class="nav nav-footer" aria-label="{{ __('Help') }}">
        @include('partials.nav-group', ['group' => $footerNavigation])
    </nav>
</aside>
