@extends('layouts.app')

@section('title', 'Tags')

@php
    use App\Support\PagePermissions;

    /** "Tickets: View, Reply · People: View" for a list of permissions. */
    $describe = fn (array $permissions): string => collect(PagePermissions::summary($permissions))
        ->map(fn (array $abilities, string $page): string => $page.': '.implode(', ', $abilities))
        ->join(' · ');
@endphp

@section('search')
    <label class="search">
        <x-icon name="search" :size="16" />
        <span class="sr-only">Search tags, departments and people</span>
        <input type="search" placeholder="Search tags, departments and people" autocomplete="off" data-search-input>
        <kbd>Ctrl K</kbd>
    </label>
@endsection

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Tags <x-icon name="tag" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Tags say what people may do on each page. Everyone has the Everyone tag; a department gives its tags to everyone in it; a person can also get extra tags.</p>
        </div>
    </div>

    {{-- Tags --}}
    @can('tags.view')
    <section class="access-section" aria-labelledby="tags-title" data-search-section>
        <div class="page-head">
            <h3 id="tags-title" class="sub-title">Tags</h3>
            @can('tags.create')
                <a href="{{ route('tags.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New tag</a>
            @endcan
        </div>
        <div class="card table-scroll">
            <table class="access-table tags-table">
                <thead><tr><th>Tag</th><th>Allows</th><th>Departments</th><th>People (directly)</th></tr></thead>
                <tbody>
                    @foreach ($tags as $tag)
                        <tr data-search-item="{{ $tag->name }} {{ $tag->description }} {{ $describe($tag->permissions ?? []) }} {{ $tag->departments->pluck('name')->join(' ') }}">
                            <td>
                                @can('tags.edit')
                                    <a href="{{ route('tags.edit', $tag) }}"><strong>{{ $tag->name }}</strong></a>
                                @else
                                    <strong>{{ $tag->name }}</strong>
                                @endcan
                                @if ($tag->is_everyone) <span class="pill status-open">Built in</span> @endif
                                @if ($tag->description)<br><span class="muted small">{{ $tag->description }}</span>@endif
                            </td>
                            <td>
                                <div class="tag-allows">
                                    @forelse (PagePermissions::summary($tag->permissions ?? []) as $page => $abilities)
                                        <div><strong>{{ $page }}:</strong> {{ implode(', ', $abilities) }}</div>
                                    @empty
                                        <span class="muted">Nothing yet</span>
                                    @endforelse
                                </div>
                            </td>
                            <td>{{ $tag->is_everyone ? 'All' : ($tag->departments->pluck('name')->join(', ') ?: '—') }}</td>
                            <td>{{ $tag->is_everyone ? 'Everyone' : $tag->users_count }}</td>
                        </tr>
                    @endforeach
                    <tr data-search-empty hidden><td colspan="4" class="muted">No tags match your search.</td></tr>
                </tbody>
            </table>
        </div>
    </section>
    @endcan

    {{-- Departments --}}
    @can('departments.view')
    <section class="access-section" aria-labelledby="departments-title" data-search-section>
        <div class="page-head">
            <h3 id="departments-title" class="sub-title">Departments</h3>
            @can('departments.create')
                <a href="{{ route('departments.create') }}" class="btn"><x-icon name="plus" :size="16" /> New department</a>
            @endcan
        </div>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Department</th><th>Tags everyone in it gets</th><th>People</th></tr></thead>
                <tbody>
                    @forelse ($departments as $department)
                        <tr data-search-item="{{ $department->name }} {{ $department->tags->pluck('name')->join(' ') }} {{ $department->users->pluck('name')->join(' ') }}">
                            <td>
                                @can('departments.edit')
                                    <a href="{{ route('departments.edit', $department) }}"><strong>{{ $department->name }}</strong></a>
                                @else
                                    <strong>{{ $department->name }}</strong>
                                @endcan
                            </td>
                            <td>
                                @forelse ($department->tags as $tag)<span class="pill">{{ $tag->name }}</span>@empty<span class="muted">None</span>@endforelse
                            </td>
                            <td>{{ $department->users->pluck('name')->join(', ') ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">No departments yet.</td></tr>
                    @endforelse
                    <tr data-search-empty hidden><td colspan="3" class="muted">No departments match your search.</td></tr>
                </tbody>
            </table>
        </div>
    </section>
    @endcan

    {{-- People --}}
    @can('people.view')
    <section class="access-section" aria-labelledby="people-title" data-search-section>
        <div class="page-head">
            <h3 id="people-title" class="sub-title">People</h3>
            <div class="page-actions">
                <a href="{{ route('people.export') }}" class="btn">Download CSV</a>
                @can('people.create')
                    <a href="{{ route('imports.show', 'people') }}" class="btn">Import CSV</a>
                    <a href="{{ route('people.create') }}" class="btn"><x-icon name="plus" :size="16" /> Add person</a>
                @endcan
            </div>
        </div>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Person</th><th>Department</th><th>Extra tags</th><th>Can (with the Everyone tag)</th><th>Last signed in</th></tr></thead>
                <tbody>
                    @foreach ($people as $person)
                        <tr data-search-item="{{ $person->name }} {{ $person->email }} {{ $person->username }} {{ $person->job_title }} {{ $person->department?->name }} {{ $person->tags->pluck('name')->join(' ') }} {{ $describe($person->permissions()) }}">
                            <td>
                                @can('people.edit')
                                    <a href="{{ route('people.edit', $person) }}"><strong>{{ $person->name }}</strong></a>
                                @else
                                    <strong>{{ $person->name }}</strong>
                                @endcan
                                <br><span class="muted small">{{ $person->email }}</span>
                            </td>
                            <td>{{ $person->department?->name ?? '—' }}</td>
                            <td>
                                @forelse ($person->tags as $tag)<span class="pill">{{ $tag->name }}</span>@empty<span class="muted">—</span>@endforelse
                            </td>
                            <td>
                                @forelse (PagePermissions::summary($person->permissions()) as $page => $abilities)
                                    <div><strong>{{ $page }}:</strong> {{ implode(', ', $abilities) }}</div>
                                @empty
                                    <span class="muted">Only their home screen and settings</span>
                                @endforelse
                            </td>
                            <td>
                                @if ($person->last_login_at)
                                    <time datetime="{{ $person->last_login_at->toIso8601String() }}" title="{{ $person->last_login_at->format('j M Y, H:i') }}">{{ $person->last_login_at->diffForHumans() }}</time>
                                @else
                                    <span class="muted">Never</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    <tr data-search-empty hidden><td colspan="5" class="muted">No people match your search.</td></tr>
                </tbody>
            </table>
        </div>

        @if ($deactivated->isNotEmpty())
            <h4 id="deactivated-title" class="sub-title">Deactivated accounts</h4>
            <p class="page-sub">They can’t sign in. What they did stays under their name.</p>
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Person</th><th>Department</th><th>Deactivated</th></tr></thead>
                    <tbody>
                        @foreach ($deactivated as $person)
                            <tr data-search-item="{{ $person->name }} {{ $person->email }} {{ $person->username }} {{ $person->department?->name }} deactivated">
                                <td>
                                    @can('people.edit')
                                        <a href="{{ route('people.edit', $person) }}"><strong>{{ $person->name }}</strong></a>
                                    @else
                                        <strong>{{ $person->name }}</strong>
                                    @endcan
                                    <br><span class="muted small">{{ $person->email }}</span>
                                </td>
                                <td>{{ $person->department?->name ?? '—' }}</td>
                                <td>{{ $person->deactivated_at->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                        <tr data-search-empty hidden><td colspan="3" class="muted">No deactivated people match your search.</td></tr>
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- Who can…? --}}
    <section class="access-section" aria-labelledby="who-can-title">
        <div class="page-head">
            <h3 id="who-can-title" class="sub-title">Who can…?</h3>
        </div>
        <form method="GET" action="{{ route('tags.index') }}#who-can-title" class="filters">
            <label class="field-inline">
                <span>Permission</span>
                <select name="can">
                    <option value="">Choose a permission</option>
                    @foreach ($permissionOptions as $permission => $label)
                        <option value="{{ $permission }}" @selected($lookup === $permission)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn">Show who</button>
        </form>
        @if ($lookup !== null)
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Person ({{ $holders->count() }})</th><th>Through</th></tr></thead>
                    <tbody>
                        @forelse ($holders as $holder)
                            <tr>
                                <td><strong>{{ $holder['person']->name }}</strong><br><span class="muted small">{{ $holder['person']->email }}</span></td>
                                <td>@foreach ($holder['tags'] as $tagName)<span class="pill">{{ $tagName }}</span>@endforeach</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="muted">Nobody with an active account can do this.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    @endcan

    {{-- History --}}
    @if ($changes->isNotEmpty())
    <section class="access-section" aria-labelledby="changes-title">
        <div class="page-head">
            <h3 id="changes-title" class="sub-title">Recent changes</h3>
        </div>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead>
                <tbody>
                    @foreach ($changes as $change)
                        <tr>
                            <td><time datetime="{{ $change->created_at->toIso8601String() }}" title="{{ $change->created_at->format('j M Y, H:i') }}">{{ $change->created_at->diffForHumans() }}</time></td>
                            <td>{{ $change->user?->name ?? 'Fort Vale (automatic)' }}</td>
                            <td>
                                {{ ucfirst($change->action) }} {{ $change->subject_type }} <strong>{{ $change->subject_name }}</strong>
                                @foreach ($change->details ?? [] as $line)
                                    <br><span class="muted small">{{ $line }}</span>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif
@endsection
