<header class="titlebar">
    <div class="titlebar-title">
        <span class="app-badge"><x-icon name="logo" :size="15" /></span>
        <h1>Fort Vale</h1>
    </div>

    <div class="titlebar-tools">
        <a class="tool-btn" href="{{ $unreadNotificationCount > 0 ? route('notifications.index') : route('dashboard').'#mentions' }}" title="Reminders and mentions">
            <x-icon name="bell" />
            @if ($openMentionCount + $unreadNotificationCount)
                <span class="badge">{{ $openMentionCount + $unreadNotificationCount }}</span>
            @endif
            <span class="sr-only">{{ $unreadNotificationCount }} unread {{ str('reminder')->plural($unreadNotificationCount) }}, {{ $openMentionCount }} unread {{ str('mention')->plural($openMentionCount) }}</span>
        </a>

        {{-- Profile --}}
        <details class="menu dropdown">
            <summary class="tool-btn avatar" title="Account">
                <span class="avatar-initials">{{ $currentUser->initials() }}</span>
                <span class="sr-only">Account: {{ $currentUser->name }}</span>
            </summary>
            <div class="menu-list menu-wide" role="menu">
                <div class="menu-profile">
                    <span class="avatar-initials avatar-lg">{{ $currentUser->initials() }}</span>
                    <span>
                        <strong>{{ $currentUser->name }}</strong>
                        <small>{{ $currentUser->job_title ?? $currentUser->email }}</small>
                    </span>
                </div>

                @canany(['tickets.view', 'tickets.create'])
                    <hr>
                @endcanany
                @can('tickets.view')
                    <a href="{{ route('tickets.index', ['assignee' => 'me']) }}" role="menuitem" class="menu-item"><x-icon name="ticket" :size="16" /> Assigned to me</a>
                    <a href="{{ route('tickets.index', ['requester' => 'me', 'status' => 'all']) }}" role="menuitem" class="menu-item"><x-icon name="inbox" :size="16" /> Tickets I opened</a>
                @endcan
                @can('tickets.create')
                    <a href="{{ route('tickets.create') }}" role="menuitem" class="menu-item"><x-icon name="plus" :size="16" /> New ticket</a>
                @endcan

                <hr>
                @can('actions-page')
                    <a href="{{ route('actions.index', $currentUser) }}" role="menuitem" class="menu-item"><x-icon name="list-checks" :size="16" /> My actions</a>
                @endcan
                <a href="{{ route('settings.edit', $currentUser) }}" role="menuitem" class="menu-item"><x-icon name="settings" :size="16" /> Settings</a>
                @can('tags-page')
                    <a href="{{ route('tags.index') }}" role="menuitem" class="menu-item"><x-icon name="tag" :size="16" /> Tags and permissions</a>
                @endcan
                <button type="button" role="menuitem" class="menu-item" data-sidebar-toggle>
                    <x-icon name="panel-left" :size="16" /> Show or hide sidebar <kbd>[</kbd>
                </button>

                <hr>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" role="menuitem" class="menu-item"><x-icon name="log-out" :size="16" /> Sign out</button>
                </form>
            </div>
        </details>
    </div>
</header>

<div class="toolbar">
    <button type="button" class="tool-btn" data-sidebar-toggle aria-controls="sidebar" aria-expanded="true" title="Hide sidebar ( [ )">
        <x-icon name="panel-left" :size="18" />
        <span class="sr-only">Show or hide sidebar</span>
    </button>

    @hasSection('search')
        @yield('search')
    @else
        <form method="GET" action="{{ route('find') }}" class="search-form" role="search">
            <label class="search">
                <x-icon name="search" :size="16" />
                <span class="sr-only">Search</span>
                <input type="search" name="q" value="{{ request()->routeIs('find') ? request('q') : '' }}" placeholder="Search" autocomplete="off" data-search-input data-find-url="{{ route('find') }}" aria-controls="find-results" aria-expanded="false">
                <kbd>Ctrl K</kbd>
            </label>
            <div class="find-results" id="find-results" role="listbox" hidden></div>
        </form>
    @endif
</div>
