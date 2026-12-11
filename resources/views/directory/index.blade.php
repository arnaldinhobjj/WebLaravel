@extends('layouts.app')

@section('title', 'Directory')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Directory <x-icon name="user" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Everyone at Fort Vale: what they do, where they sit and how to reach them.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('directory.org-chart') }}" class="btn">Org chart</a>
        </div>
    </div>

    <form method="GET" action="{{ route('directory.index') }}" class="filters" data-auto-submit>
        <label class="field-inline directory-search">
            <span class="sr-only">Search people</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Name, job title, username or email" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Department</span>
            <select name="department">
                <option value="">All ({{ $total }})</option>
                @foreach ($departments as $choice)
                    <option value="{{ $choice->id }}" @selected($department === (string) $choice->id)>{{ $choice->name }} ({{ $choice->users_count }})</option>
                @endforeach
                @if ($withoutDepartment > 0)
                    <option value="none" @selected($department === 'none')>No department ({{ $withoutDepartment }})</option>
                @endif
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($people->isEmpty())
        <div class="empty-state">
            <x-icon name="user" :size="28" />
            <p><strong>Nobody matches.</strong></p>
            <p><a href="{{ route('directory.index') }}" class="link-btn">Show everyone</a></p>
        </div>
    @else
        <p class="muted small directory-count">{{ $people->total() }} {{ str('person')->plural($people->total()) }}</p>
        <ul class="directory-grid">
            @foreach ($people as $person)
                <li class="card directory-card">
                    <span class="avatar-initials avatar-lg" aria-hidden="true">{{ $person->initials() }}</span>
                    <div class="directory-card-body">
                        <a href="{{ route('directory.show', $person) }}" class="directory-name">{{ $person->name }}</a>
                        <span class="muted">{{ $person->job_title ?: 'No job title' }}</span>
                        <span class="muted small">{{ $person->department?->name ?? 'No department' }}</span>
                        <a href="mailto:{{ $person->email }}" class="small directory-email">{{ $person->email }}</a>
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $people->links() }}
    @endif
@endsection
